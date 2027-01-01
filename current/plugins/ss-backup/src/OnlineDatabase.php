<?php

namespace SSBackup;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Only owned private snapshot files are removed, under the worker lock; no user-supplied deletion targets. See docs/STATIC-ANALYSIS.md.

/** One connection/process owns the entire online InnoDB snapshot. */
final class OnlineDatabase
{
    public static function engine(?string $preference = null): string
    {
        $choice = defined('SS_BACKUP_DATABASE_ENGINE') ? SS_BACKUP_DATABASE_ENGINE : ($preference ?? Settings::get()['database_engine']);
        if (!in_array($choice, ['auto', 'native', 'php'], true)) {
            throw new Failure('SS_BACKUP_DATABASE_ENGINE must be auto, native or php.');
        }
        $tls = defined('MYSQL_CLIENT_FLAGS') && (MYSQL_CLIENT_FLAGS & MYSQLI_CLIENT_SSL);
        if ($choice !== 'php' && NativeDump::binary() && !$tls) {
            return 'native';
        }
        if ($choice === 'native') {
            throw new Failure('Native snapshots need an executable compatible dump client and supported connection settings. Use auto/php or ask your host to configure SS_BACKUP_DUMP_BINARY.');
        }
        return 'php';
    }

    public static function snapshot(array &$job): void
    {
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        $path = Storage::directory($job['id']).'/database';
        // A terminated connection has no resumable transaction. Always begin again.
        if (is_dir($path)) {
            Storage::removeTree($path);
        }
        foreach (glob(Storage::directory($job['id']).'/capture-*', GLOB_ONLYDIR) ?: [] as $oldCapture) {
            if (preg_match('/\Acapture-[a-f0-9]{32}\z/D', basename($oldCapture))) { Storage::removeTree($oldCapture); }
        }
        $job['capture_directory'] = 'capture-'.bin2hex(random_bytes(16));
        $path = Storage::directory($job['id']).'/'.$job['capture_directory'];
        unset($job['db'], $job['database_manifest'], $job['database_table_names']);
        foreach (glob(Storage::directory($job['id']).'/native-output-*.tmp') ?: [] as $old) {
            // An orphaned read-only client may still own the old inode. New attempts
            // always use another filename and can never append to its snapshot.
            unlink($old);
        }
        $job['phase'] = 'database';
        $job['database_attempts'] = (int)($job['database_attempts'] ?? 0) + 1;
        if ($job['database_attempts'] > 3) {
            throw new Failure('The host repeatedly interrupted the online snapshot worker. Ask your host for a persistent CLI/server runner or a suitable PHP-FPM execution limit, then Resume. No partial snapshot was published.');
        }
        $job['db_export_version'] = 4;
        $job['database_engine'] = self::engine($job['settings']['database_engine'] ?? 'auto');
        Capacity::check(Capacity::database($job['database_engine']), 'Database capture');
        $job['warnings']['consistency'] = 'Online InnoDB database snapshot: normal post edits can continue. Avoid plugin/schema updates during capture. Files have a separate capture window; this is not an atomic database-plus-files snapshot.';
        Storage::log($job, 'Preparing online database snapshot ('.$job['database_engine'].')');
        Storage::save($job);
        $names = Database::tables();
        if (count($names) > 2000) {
            throw new Failure('More than 2,000 site tables; automatic recovery scope exceeded.');
        }
        $schemas = [];
        foreach ($names as $name) {
            AsyncWorker::checkCancel($job['id']);
            $schemas[$name] = Database::inspect($name);
        }
        $started = gmdate('c');
        $writer = new SnapshotWriter($job, $schemas);
        try {
            if ($job['database_engine'] === 'native') {
                try {
                    NativeDump::run($job, $schemas, $writer, NativeDump::binary());
                } catch (NativeFailure $error) {
                    $choice = defined('SS_BACKUP_DATABASE_ENGINE') ? SS_BACKUP_DATABASE_ENGINE : ($job['settings']['database_engine'] ?? 'auto');
                    if ($choice !== 'auto') { throw $error; }
                    $writer->close();
                    Storage::removeTree($path);
                    $job['warnings']['native_fallback'] = $error->getMessage().' A fresh PHP snapshot was used.';
                    $job['database_engine'] = 'php';
                    Storage::save($job);
                    $started = gmdate('c');
                    $writer = new SnapshotWriter($job, $schemas);
                    self::php($schemas, $writer);
                }
            } else {
                self::php($schemas, $writer);
            }
            // A schema change is not ordinary content editing. Refuse publication.
            if (Database::tables() !== $names) {
                throw new Failure('The database table set changed during snapshot. Avoid plugin/schema updates and retry.');
            }
            foreach ($schemas as $name => $schema) {
                $after = Database::inspect($name);
                // AUTO_INCREMENT can change under ordinary inserts without changing DDL semantics.
                if (self::definition($after['create']) !== self::definition($schema['create'])) {
                    throw new Failure('A table definition changed during snapshot. Avoid plugin/schema updates and retry.');
                }
            }
            AsyncWorker::checkCancel($job['id']);
            $manifest = ['prefix' => $GLOBALS['wpdb']->prefix, 'timezone' => '+00:00', 'snapshot' => ['mode' => 'online-innodb', 'engine' => $job['database_engine'], 'capture_started_at' => $started, 'capture_finished_at' => gmdate('c')], 'tables' => $writer->schemas()];
            Support::write($path.'/schema.json', Support::json($manifest));
            $writer->close();
            Storage::assertLease(true);
            AsyncWorker::checkCancel($job['id']);
            $published = Storage::directory($job['id']).'/database';
            if (file_exists($published) || !rename($path, $published)) {
                throw new Failure('Cannot publish completed snapshot directory. Check private storage directory rename support; no backup was published.');
            }
            unset($job['capture_directory']);
            $job['database_snapshot'] = $manifest['snapshot'];
            unset($job['database_attempts']);
            $job['phase'] = 'scan';
            $job['progress'] = 33;
            Storage::log($job, 'Online database snapshot complete. Source data was read once; archive integrity verification follows.');
        } finally {
            $writer->close();
            foreach (['native-client.cnf', 'native-error.tmp', 'snapshot-progress.json', 'snapshot-row.tmp'] as $name) {
                $file = Storage::directory($job['id']).'/'.$name;
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public static function definition(string $sql): string
    {
        return preg_replace('/\bAUTO_INCREMENT=[0-9]+\b/', 'AUTO_INCREMENT=0', $sql);
    }

    private static function php(array $schemas, SnapshotWriter $writer): void
    {
        $db = new SnapshotConnection(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $db->suppress_errors(true);
        $query = static function (string $sql) use ($db) {
            $result = $db->query($sql);
            if ($result === false) {
                throw new Failure('Online database read failed. Check database connectivity and retry; the interrupted snapshot must restart.');
            }
            return $result;
        };
        try {
            $query("SET SESSION time_zone='+00:00'");
            $query('SET SESSION character_set_results=binary');
            $query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            foreach ($schemas as $table => $schema) {
                $writer->table($table, $schema['columns']);
                if (!$schema['primary']) {
                    self::noKey($db, $query, $table, $schema, $writer);
                } else {
                    self::keyed($db, $query, $table, $schema, $writer);
                }
            }
            $query('COMMIT');
        } finally {
            try {
                $db->query('ROLLBACK');
            } catch (\Throwable $ignored) {
                // A lost connection cannot be rolled back; the server owns its cleanup.
            }
            $db->close();
        }
    }

    private static function keyed(\wpdb $db, callable $query, string $table, array $schema, SnapshotWriter $writer): void
    {
        $last = null;
        $select = implode(',', array_map([Support::class, 'identifier'], $schema['columns']));
        $alias = 'ss_snapshot_bytes';
        while (in_array($alias, $schema['columns'], true)) {
            $alias .= '_';
        }
        $length = '('.implode('+', array_map(static fn ($c) => 'COALESCE(OCTET_LENGTH('.Support::identifier($c).'),0)', $schema['columns'])).') AS '.Support::identifier($alias);
        $primary = $schema['primary'];
        $order = ' ORDER BY '.implode(',', array_map([Support::class, 'identifier'], $primary));
        $info = $db->get_results('SHOW FULL COLUMNS FROM '.Support::identifier($table), ARRAY_A);
        if ($db->last_error) {
            throw new Failure('Cannot inspect snapshot key types.');
        }
        $types = array_column($info, 'Type', 'Field');
        $collations = array_column($info, 'Collation', 'Field');
        $keys = implode(',', array_map([Support::class, 'identifier'], $primary));
        while (true) {
            $writer->heartbeat();
            $conditions = $table === $GLOBALS['wpdb']->options ? ['NOT '.Support::runtimePredicate()] : [];
            if ($last !== null) {
                $conditions[] = self::seek($db, $primary, $types, $collations, $last);
            }
            $where = $conditions ? ' WHERE '.implode(' AND ', $conditions) : '';
            $tail = ' FROM '.Support::identifier($table).$where.$order;
            $probe = $db->get_results('SELECT '.$length.','.$keys.$tail.' LIMIT 2048', ARRAY_A);
            if ($db->last_error || !is_array($probe)) {
                throw new Failure('Cannot read online snapshot batch lengths.');
            }
            if (!$probe) {
                break;
            }
            $budget = min(2097152, max(131072, intdiv(Support::memoryAvailable(), 16)));
            $bytes = 0;
            $count = 0;
            foreach ($probe as $row) {
                $size = (int)$row[$alias];
                if ($size > DatabaseStream::THRESHOLD || ($count && $bytes + $size + 1024 > $budget)) {
                    break;
                }
                $bytes += $size + 1024;
                $count++;
            }
            if ($count) {
                $rows = $db->get_results('SELECT '.$select.$tail.' LIMIT '.$count, ARRAY_A);
                if ($db->last_error || count($rows) !== $count) {
                    throw new Failure('Cannot read online snapshot rows.');
                }
                foreach ($rows as $row) {
                    $writer->begin();
                    foreach ($schema['columns'] as $column) {
                        $writer->value($row[$column] === null ? null : (string)$row[$column], true);
                    }
                    $writer->end();
                }
                $last = array_intersect_key(end($rows), array_flip($primary));
                unset($rows);
            } else {
                $row = $probe[0];
                $equal = [];
                foreach ($primary as $key) {
                    $equal[] = Support::identifier($key).'='.self::key($db, $types[$key], $collations[$key], (string)$row[$key]);
                }
                self::large($db, $table, $schema, ' WHERE '.implode(' AND ', $equal).' LIMIT 1', $writer);
                $last = array_intersect_key($row, array_flip($primary));
            }
        }
    }

    public static function key(\wpdb $db, string $type, ?string $collation, string $value): string
    {
        if (preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)\b/i', $type)) {
            if (!preg_match('/\A-?[0-9]+\z/D', $value)) {
                throw new Failure('Invalid integer snapshot key.');
            }
            return $value;
        }
        $hex = "X'".bin2hex($value)."'";
        if ($collation !== null) {
            $charset = strstr($collation, '_', true);
            if (!$charset || !preg_match('/\A[a-zA-Z0-9_]+\z/D', $collation) || !preg_match('/\A[a-zA-Z0-9]+\z/D', $charset)) {
                throw new Failure('Unsupported snapshot key collation.');
            }
            return 'CONVERT('.$hex.' USING '.$charset.') COLLATE '.$collation;
        }
        return preg_match('/^(?:binary|varbinary|bit)\b/i', $type) ? $hex : $db->prepare('%s', $value);
    }

    public static function seek(\wpdb $db, array $primary, array $types, array $collations, array $last): string
    {
        $or = [];
        $equal = [];
        foreach ($primary as $name) {
            $column = Support::identifier($name);
            $literal = self::key($db, $types[$name], $collations[$name], (string)$last[$name]);
            $or[] = '('.implode(' AND ', array_merge($equal, [$column.'>'.$literal])).')';
            $equal[] = $column.'='.$literal;
        }
        return '('.implode(' OR ', $or).')';
    }

    public static function large(\wpdb $db, string $table, array $schema, string $tail, SnapshotWriter $writer): void
    {
        $lengths = $db->get_row('SELECT '.implode(',', array_map(static fn ($c) => 'OCTET_LENGTH('.Support::identifier($c).')', $schema['columns'])).' FROM '.Support::identifier($table).$tail, ARRAY_N);
        if ($db->last_error || !is_array($lengths)) {
            throw new Failure('Cannot read large snapshot value lengths.');
        }
        $writer->begin();
        foreach ($schema['columns'] as $i => $column) {
            $length = $lengths[$i];
            $writer->value($length === null ? null : '', true);
            for ($offset = 0; $offset < (int)$length; $offset += DatabaseStream::CHUNK) {
                $writer->heartbeat();
                $size = min(DatabaseStream::CHUNK, $length - $offset);
                $value = $db->get_var('SELECT SUBSTRING(CAST('.Support::identifier($column).' AS BINARY),'.($offset + 1).','.$size.') FROM '.Support::identifier($table).$tail);
                if ($db->last_error || !is_string($value) || strlen($value) !== $size) {
                    throw new Failure('Large snapshot read failed; restart this database snapshot.');
                }
                $writer->value($value);
            }
        }
        $writer->end();
    }

    private static function noKey(\wpdb $db, callable $query, string $table, array $schema, SnapshotWriter $writer): void
    {
        $length = implode('+', array_map(static fn ($c) => 'COALESCE(OCTET_LENGTH('.Support::identifier($c).'),0)', $schema['columns']));
        $max = $db->get_var('SELECT MAX('.$length.') FROM '.Support::identifier($table));
        if ($db->last_error) {
            throw new Failure('Cannot bound the memory of an unkeyed table.');
        }
        if ((int)$max > DatabaseStream::THRESHOLD) {
            // Rare unkeyed large rows retain a stable table scan within THIS transaction.
            // The native adapter avoids this compatibility path entirely.
            for ($offset = 0; ; $offset++) {
                $exists = $db->get_var('SELECT 1 FROM '.Support::identifier($table).' USE INDEX () LIMIT 1 OFFSET '.$offset);
                if ($db->last_error) {
                    throw new Failure('Cannot scan an unkeyed snapshot table.');
                }
                if ($exists === null) {
                    return;
                }
                self::large($db, $table, $schema, ' USE INDEX () LIMIT 1 OFFSET '.$offset, $writer);
            }
        }
        $dbh = $db->dbh;
        $sql = 'SELECT '.implode(',', array_map([Support::class, 'identifier'], $schema['columns'])).' FROM '.Support::identifier($table).' USE INDEX ()';
        // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_query -- wpdb buffers complete results; this schema-quoted read requires MYSQLI_USE_RESULT after a server-side row-size bound.
        $result = mysqli_query($dbh, $sql, MYSQLI_USE_RESULT);
        if (!$result) {
            throw new Failure('Cannot stream an unkeyed snapshot table.');
        }
        try {
            // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_fetch_assoc -- Bounded unbuffered snapshot rows, with no direct request data.
            while (($row = mysqli_fetch_assoc($result)) !== null) {
                if ($row === false) {
                    throw new Failure('Unkeyed snapshot stream failed.');
                }
                $writer->begin();
                foreach ($schema['columns'] as $name) {
                    $writer->value($row[$name], true);
                }
                $writer->end();
            }
            // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- An unbuffered server error can resemble EOF; inspect it before a later query clears the error.
            if (mysqli_errno($dbh) !== 0) {
                throw new Failure('Unkeyed snapshot stream was interrupted. No partial table can be published.');
            }
        } finally {
            // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_free_result -- Explicitly release the owned unbuffered result before reusing the retained snapshot connection.
            mysqli_free_result($result);
        }
    }
}

/** wpdb must never silently reconnect and continue with a DIFFERENT snapshot. */
final class SnapshotConnection extends \wpdb
{
    public function close()
    {
        // wpdb::prepare registers an object-bound query filter. Closing mysqli alone leaves it reachable.
        remove_filter('query', [$this, 'remove_placeholder_escape'], 0);
        return parent::close();
    }
    public function db_connect($allow_bail = true)
    {
        if (!parent::db_connect(false)) {
            throw new Failure('Cannot open the online snapshot connection. Check database connection limits and retry.');
        }
        return true;
    }
    public function check_connection($allow_bail = true)
    {
        throw new Failure('Snapshot connection was lost. Retry starts a fresh transaction; partial data cannot be resumed.');
    }
}
