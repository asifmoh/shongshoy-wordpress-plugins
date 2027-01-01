<?php

namespace SSBackup;

defined('ABSPATH') || exit;

/** Short read-only transactions, immutable gzip segments and durable keyset cursors. */
final class SharedDatabase
{
    public static function step(array &$job): void
    {
        $base = Storage::directory($job['id']);
        if (!isset($job['shared'])) {
            if (!extension_loaded('zlib')) { throw new Failure('PHP zlib is required for shared-hosting capture.'); }
            $names = Database::tables();
            if (count($names) > 2000) { throw new Failure('More than 2,000 site tables are not supported.'); }
            $job['capture_directory'] = 'capture-'.bin2hex(random_bytes(16));
            if (!wp_mkdir_p($base.'/'.$job['capture_directory'])) { throw new Failure('Cannot create private capture directory.'); }
            $job['shared'] = ['names' => $names, 'tables' => [], 'index' => 0, 'cursor' => null, 'upper' => null, 'offset' => 0, 'started' => gmdate('c'), 'verify' => 0];
            $job['database_engine'] = 'shared-gzip';
            $job['warnings']['consistency'] = 'Resumable database export across short transactions. Normal post edits may continue; this is a rolling backup, not one atomic database snapshot. Avoid plugin/schema changes. Use Online snapshot for transactional consistency (requires a persistent worker).';
            Storage::save($job);
        }
        $state = &$job['shared'];
        $dir = $base.'/'.$job['capture_directory'];
        // A missing generation is never recreated: its recorded chunks are irreplaceable.
        if (!is_dir($dir) && is_file($base.'/database/schema.json')) {
            $published = Support::read($base.'/database/schema.json');
            if (($published['snapshot']['generation'] ?? '') === $job['capture_directory']) {
                $job['database_snapshot'] = $published['snapshot']; $job['phase'] = 'scan';
                unset($job['capture_directory'], $job['shared']); Storage::save($job); return;
            }
        }
        if (!is_dir($dir) || is_link($dir)) { throw new Failure('The private capture directory disappeared. Start a new backup; recorded chunks cannot be reconstructed.'); }
        if ($state['index'] >= count($state['names'])) {
            self::publish($job);
            return;
        }
        $table = $state['names'][$state['index']];
        if (!isset($state['tables'][$table])) {
            $schema = Database::inspect($table);
            $schema['files'] = [];
            $schema['compressed'] = true;
            $state['tables'][$table] = $schema;
            if (!$schema['primary']) { $job['warnings']['unkeyed'] = 'Unkeyed tables use offset scans. Concurrent changes to those tables may omit or repeat rows; use Online snapshot when exact consistency is required.'; }
            Storage::save($job);
        }
        $schema = $state['tables'][$table];
        // Remove only uncommitted output from a killed attempt of THIS table.
        $prefix = hash('sha256', $table);
        foreach (glob($dir.'/'.$prefix.'-*.ndjson.gz') ?: [] as $old) {
            if (!in_array(basename($old), $schema['files'], true)) { Storage::removeTree($old); }
        }
        foreach ($schema['files'] as $file) {
            if (!is_file($dir.'/'.$file)) { throw new Failure('A completed database segment disappeared. Start a new backup.'); }
        }
        $batch = $schema;
        $batch['segment_start'] = count($schema['files']);
        if ($batch['segment_start'] >= 999999) { throw new Failure('Database segment count exceeded the safe filename limit.'); }
        $batch['file'] = $prefix.'-'.sprintf('%06d', $batch['segment_start'] + 1).'.ndjson.gz';
        $batch['files'] = [$batch['file']];
        $batch['rows'] = 0;
        $batch['digest'] = str_repeat('0', 64);
        $writer = new SnapshotWriter(array_merge($job, ['compressed_capture' => true, 'snapshot_rows_base' => $schema['rows']]), [$table => $batch]);
        $db = new SnapshotConnection(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $db->suppress_errors(true);
        $done = false;
        try {
            foreach (["SET SESSION time_zone='+00:00'", 'SET SESSION character_set_results=binary', 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY'] as $sql) {
                if ($db->query($sql) === false) { throw new Failure('Cannot start the bounded database read transaction.'); }
            }
            $writer->table($table, $schema['columns']);
            $primary = $schema['primary'];
            $keys = implode(',', array_map([Support::class, 'identifier'], $primary));
            $order = $primary ? ' ORDER BY '.implode(',', array_map([Support::class, 'identifier'], $primary)) : '';
            $from = ' FROM '.Support::identifier($table).($primary ? '' : ' USE INDEX ()');
            if ($state['upper'] === null && $primary) {
                $upper = $db->get_row('SELECT '.$keys.$from.' ORDER BY '.implode(',', array_map(static fn ($c) => Support::identifier($c).' DESC', $primary)).' LIMIT 1', ARRAY_A);
                self::check($db);
                $state['upper'] = $upper ? self::encode($upper) : [];
            }
            if (!$primary && !isset($state['limit'])) {
                $state['limit'] = (int)$db->get_var('SELECT COUNT(*)'.$from);
                self::check($db);
            }
            $deadline = microtime(true) + 2;
            $bytes = 0;
            $scanned = 0;
            do {
                $writer->heartbeat();
                $where = $table === $GLOBALS['wpdb']->options ? ['NOT '.Support::runtimePredicate()] : [];
                if ($primary) {
                    if ($state['upper'] === []) { $done = true; break; }
                    if ($state['cursor'] !== null) { $where[] = OnlineDatabase::seek($db, $primary, $schema['column_types'], $schema['collations'], self::decode($state['cursor'])); }
                    $where[] = 'NOT '.OnlineDatabase::seek($db, $primary, $schema['column_types'], $schema['collations'], self::decode($state['upper']));
                } elseif ($state['offset'] >= $state['limit']) { $done = true; break; }
                $tail = $from.($where ? ' WHERE '.implode(' AND ', $where) : '').$order;
                $offset = $primary ? '' : ' OFFSET '.(int)$state['offset'];
                $alias = 'ss_chunk_bytes';
                while (in_array($alias, $schema['columns'], true)) { $alias .= '_'; }
                $length = '('.implode('+', array_map(static fn ($c) => 'COALESCE(OCTET_LENGTH('.Support::identifier($c).'),0)', $schema['columns'])).') AS '.Support::identifier($alias);
                $probeLimit = $primary ? 2048 : min(2048, $state['limit'] - $state['offset']);
                $probe = $db->get_results('SELECT '.$length.($primary ? ','.$keys : '').$tail.' LIMIT '.$probeLimit.$offset, ARRAY_A);
                self::check($db);
                if (!$probe) { $done = true; break; }
                $count = 0;
                $estimate = 0;
                $budget = min(2097152, max(131072, intdiv(Support::memoryAvailable(), 12)));
                foreach ($probe as $row) {
                    $n = (int)$row[$alias];
                    if ($n > DatabaseStream::THRESHOLD || ($count && $estimate + $n + 512 > $budget)) { break; }
                    $count++; $estimate += $n + 512;
                }
                if (isset($state['large'])) { $count = 0; }
                if ($count) {
                    $rows = $db->get_results('SELECT '.implode(',', array_map([Support::class, 'identifier'], $schema['columns'])).$tail.' LIMIT '.$count.$offset, ARRAY_A);
                    self::check($db);
                    if (count($rows) !== $count) { throw new Failure('The database batch was interrupted; its uncommitted chunks will be retried.'); }
                    foreach ($rows as $row) {
                        $writer->begin();
                        foreach ($schema['columns'] as $column) { $writer->value($row[$column] === null ? null : (string)$row[$column], true); }
                        $writer->end();
                    }
                    if ($primary) { $state['cursor'] = self::encode(array_intersect_key(end($rows), array_flip($primary))); }
                    $bytes += array_sum(array_column(array_slice($probe, 0, $count), $alias));
                } else {
                    $row = $probe[0];
                    $equal = [];
                    foreach ($primary as $key) { $equal[] = Support::identifier($key).'='.OnlineDatabase::key($db, $schema['column_types'][$key], $schema['collations'][$key], (string)$row[$key]); }
                    $largeTail = $primary ? ' WHERE '.implode(' AND ', $equal).' LIMIT 1' : ' USE INDEX () LIMIT 1 OFFSET '.(int)$state['offset'];
                    $finished = self::largeStep($db, $table, $schema, $largeTail, $writer, $state);
                    if (!$finished) { break; }
                    if ($primary) { $state['cursor'] = self::encode(array_intersect_key($row, array_flip($primary))); }
                    $count = 1;
                    $bytes += (int)$row[$alias];
                }
                $state['offset'] += $count;
                $scanned += $count;
            } while (microtime(true) < $deadline && $bytes < 8388608 && $scanned < 100000);
            if ($db->query('COMMIT') === false) { throw new Failure('Database batch connection was interrupted.'); }
            $captured = $writer->schemas()[$table];
            $writer->close();
            foreach ($captured['files'] as $file) {
                $schema['files'][] = $file;
                $footer = unpack('Vcrc/Vbytes', file_get_contents($dir.'/'.$file, false, null, -8));
                $schema['segments'][$file] = ['raw_bytes' => $footer['bytes'], 'size' => filesize($dir.'/'.$file), 'sha256' => hash_file('sha256', $dir.'/'.$file)];
            }
            $schema['file'] = $schema['files'][0];
            $schema['rows'] += $captured['rows'];
            $schema['digest'] = hash('sha256', $schema['digest'].$captured['digest']);
            $schema['digest_algorithm'] = 'batch-chain-sha256';
            $state['tables'][$table] = $schema;
            if ($done) {
                $state['index']++;
                $state['cursor'] = $state['upper'] = null;
                $state['offset'] = 0;
                unset($state['limit']);
            }
            $job['progress'] = 2 + (int)(30 * $state['index'] / count($state['names']));
            Storage::log($job, 'Compressed database export: '.$table.' — '.$schema['rows'].' rows; completed batches retained');
            Storage::save($job); // Cursor and immutable segment inventory publish together.
        } finally {
            try { $db->query('ROLLBACK'); } catch (\Throwable $ignored) {}
            $db->close();
            $writer->close();
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fixed owned private progress file, under the verified worker lease; no request/archive deletion target.
            if (is_file($base.'/snapshot-progress.json')) { unlink($base.'/snapshot-progress.json'); }
        }
    }
    /** Resume a large row without retaining a connection or a whole raw-value spool. */
    private static function largeStep(\wpdb $db, string $table, array $schema, string $tail, SnapshotWriter $writer, array &$state): bool
    {
        $expressions = [];
        foreach ($schema['columns'] as $name) {
            $column = Support::identifier($name);
            $expressions[] = 'OCTET_LENGTH('.$column.')';
            $expressions[] = 'SHA2(CAST('.$column.' AS BINARY),256)';
        }
        $metadata = $db->get_row('SELECT '.implode(',', $expressions).' FROM '.Support::identifier($table).$tail, ARRAY_N);
        self::check($db);
        if (!$metadata) { throw new Failure('A large source row disappeared. Start a new backup.'); }
        $lengths = [];
        $hashes = [];
        foreach ($schema['columns'] as $i => $name) {
            $length = $metadata[2 * $i] === null ? null : (int)$metadata[2 * $i];
            $hash = $metadata[2 * $i + 1];
            if (($length !== null && ($length < 0 || $length > 4294967295 || !is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/D', $hash))) || ($length === null && $hash !== null)) { throw new Failure('The database could not fingerprint a large value. Safe cross-request capture requires working SHA2 support.'); }
            $lengths[] = $length;
            $hashes[] = $hash;
        }
        if (!isset($state['large'])) {
            $state['large'] = ['lengths' => $lengths, 'hashes' => $hashes, 'column' => 0, 'offset' => 0];
            $writer->frame(['type' => 'start', 'lengths' => $lengths]);
        } elseif ($state['large']['lengths'] !== $lengths || $state['large']['hashes'] !== $hashes) {
            throw new Failure('A large source row changed between capture requests. No mixed row was published. Start a new backup after that value stops changing, or use Online snapshot.');
        }
        $row = &$state['large'];
        $packet = (int)$db->get_var('SELECT @@max_allowed_packet');
        self::check($db);
        if ($packet < 196608) { throw new Failure('The database max_allowed_packet must be at least 192 KiB.'); }
        $deadline = microtime(true) + 1;
        $bytes = 0;
        while ($row['column'] < count($schema['columns'])) {
            $i = $row['column'];
            $length = $lengths[$i];
            if ($length === null || $row['offset'] === $length) { $row['column']++; $row['offset'] = 0; continue; }
            $readBudget = max(DatabaseStream::CHUNK, intdiv(min(1048576, $packet - 16384, max(DatabaseStream::CHUNK, intdiv(Support::memoryAvailable(), 8))), DatabaseStream::CHUNK) * DatabaseStream::CHUNK);
            $size = min($readBudget, $length - $row['offset']);
            $value = $db->get_var('SELECT SUBSTRING(CAST('.Support::identifier($schema['columns'][$i]).' AS BINARY),'.($row['offset'] + 1).','.$size.') FROM '.Support::identifier($table).$tail);
            self::check($db);
            if (!is_string($value) || strlen($value) !== $size) { throw new Failure('Large database chunk read failed; resume the last committed batch.'); }
            for ($part = 0; $part < $size; $part += DatabaseStream::CHUNK) {
                $chunk = substr($value, $part, DatabaseStream::CHUNK);
                $writer->frame(['type' => 'chunk', 'column' => $i, 'offset' => $row['offset'], 'data' => base64_encode($chunk)]);
                $row['offset'] += strlen($chunk);
            }
            $bytes += $size;
            $writer->heartbeat();
            if ($bytes >= 2097152 || microtime(true) >= $deadline) { return false; }
        }
        $writer->frame(['type' => 'end']);
        unset($state['large']);
        return true;
    }

    private static function publish(array &$job): void
    {
        $state = &$job['shared'];
        $base = Storage::directory($job['id']);
        $dir = $base.'/'.$job['capture_directory'];
        if (Database::tables() !== $state['names']) { throw new Failure('The site table set changed. Avoid schema/plugin updates and start a new backup.'); }
        // Verify one table per request; no second source-row scan.
        if ($state['verify'] < count($state['names'])) {
            $name = $state['names'][$state['verify']];
            $schema = $state['tables'][$name];
            if (OnlineDatabase::definition(Database::inspect($name)['create']) !== OnlineDatabase::definition($schema['create'])) { throw new Failure('A table definition changed. Start a new backup after schema updates finish.'); }
            foreach ($schema['segments'] as $file => $meta) {
                $path = $dir.'/'.$file;
                if (!is_file($path) || is_link($path) || filesize($path) !== $meta['size'] || !hash_equals($meta['sha256'], hash_file('sha256', $path))) { throw new Failure('A completed compressed database segment is missing or corrupt. Start a new backup.'); }
            }
            $state['verify']++;
            Storage::log($job, 'Checking compressed database table '.$state['verify'].' / '.count($state['names']));
            return;
        }
        $snapshot = ['generation' => $job['capture_directory'], 'mode' => 'rolling-transactions', 'engine' => 'shared-gzip', 'capture_started_at' => $state['started'], 'capture_finished_at' => gmdate('c')];
        Support::write($dir.'/schema.json', Support::json(['prefix' => $GLOBALS['wpdb']->prefix, 'timezone' => '+00:00', 'snapshot' => $snapshot, 'tables' => $state['tables']]));
        Storage::assertLease(true);
        AsyncWorker::checkCancel($job['id']);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic local publication of an owned validated generation cannot use a remote filesystem transport.
        if (file_exists($base.'/database') || !rename($dir, $base.'/database')) { throw new Failure('Cannot publish the compressed database capture.'); }
        // Save publication before discarding its resumable capture state.
        $job['database_export_bytes'] = $job['database_compressed_bytes'] = 0;
        foreach ($state['tables'] as $schema) {
            foreach ($schema['segments'] as $meta) { $job['database_export_bytes'] += $meta['raw_bytes'] ?? 0; $job['database_compressed_bytes'] += $meta['size']; }
        }
        $job['database_snapshot'] = $snapshot;
        $job['phase'] = 'scan';
        unset($job['capture_directory'], $job['shared']);
        Storage::save($job);
    }
    private static function check(\wpdb $db): void
    {
        if ($db->last_error) { throw new Failure('Database read failed. Fix connectivity, then resume the last completed batch.'); }
    }
    private static function encode(array $row): array
    {
        return array_map(static fn ($v) => base64_encode((string)$v), $row);
    }
    private static function decode(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $raw = is_string($value) ? base64_decode($value, true) : false;
            if ($raw === false) { throw new Failure('Invalid saved database cursor.'); }
            $out[$key] = $raw;
        }
        return $out;
    }
}
