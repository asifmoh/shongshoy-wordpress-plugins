<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Restore
{
    private static function index(array $job): string
    {
        return 'ssbi_'.substr(hash('sha256', DB_NAME.$GLOBALS['wpdb']->prefix), 0, 8).'_'.Support::id($job['id']);
    }
    public static function create(string $backup, array $components): array
    {
        return Storage::lock(static function () use ($backup, $components) {
            if (Storage::active()) {
                throw new Failure('Finish or cancel the active job first.');
            }
            $source = Storage::job($backup);
            if ($source['kind'] !== 'backup' || $source['status'] !== 'complete') {
                throw new Failure('Restore requires a completed backup.');
            }
            if (in_array('database', $components, true)) {
                global $wpdb;
                $server = $wpdb->db_server_info();
                $minimum = str_contains($server, 'MariaDB') ? '10.6' : '8.0';
                if (version_compare($wpdb->db_version(), $minimum, '<')) {
                    throw new Failure('Database restore requires MySQL 8.0+ or MariaDB 10.6+ for crash-safe atomic table replacement.');
                }
            }
            $components = Support::selected($components);
            if (array_diff($components, $source['components'])) {
                throw new Failure('Selected components do not exist in this backup.');
            }
            $id = bin2hex(random_bytes(16));
            wp_mkdir_p(Storage::directory($id));
            $job = ['id' => $id,'kind' => 'restore','restore_of' => $backup,'status' => 'running','phase' => 'restore_verify','components' => $components,'parts' => $source['parts'],'created_at' => gmdate('c'),'message' => 'Validating every backup part before making changes','progress' => 1,'verify_index' => 0,'cursor' => 0,'files' => 0,'bytes' => 0,'warnings' => [],'rollback_available' => false];
            Support::query('CREATE TABLE '.Support::identifier(self::index($job)).' (id bigint unsigned NOT NULL AUTO_INCREMENT, path_hash char(64) NOT NULL, path text NOT NULL, part varchar(128) NOT NULL, metadata longtext NOT NULL, PRIMARY KEY(id), UNIQUE KEY path_hash(path_hash)) ENGINE=InnoDB');
            Storage::save($job);
            Storage::activateJob($job);
            Plugin::wake();
            return Storage::publicJob($job);
        });
    }
    public static function step(array &$job): void
    {
        match($job['phase']) {
            'restore_verify' => self::verifyStep($job), 'restore_stage' => self::stageStep($job),
            'restore_database' => self::databaseStep($job), 'restore_files' => self::filesStep($job),
            'restore_commit' => self::commit($job), 'rollback_files' => self::rollbackStep($job),
            default => throw new Failure('Unknown restore phase.'),
        };
    }
    private static function verifyStep(array &$job): void
    {
        global $wpdb;
        $names = array_keys($job['parts']);
        $i = $job['verify_index'];
        if ($i >= count($names)) {
            if (count($names) !== $job['source_header']['total_parts']) {
                throw new Failure('Backup is missing one or more archive parts.');
            }
            $free = disk_free_space(Storage::root());
            if ($free !== false && $free < $job['bytes'] + ($job['rollback_bytes'] ?? $job['bytes']) + 67108864) {
                throw new Failure('Insufficient private disk space for staging and rollback.');
            }
            $job['phase'] = 'restore_stage';
            $job['cursor'] = 0;
            return;
        }
        $name = $names[$i];
        $path = Storage::directory($job['restore_of']).'/'.$name;
        if (!is_file($path)) {
            Cloud::downloadStep($job, Storage::job($job['restore_of']), $name);
            Storage::log($job, 'Retrieving cloud archive: '.$name);
            return;
        }
        if (!hash_equals($job['parts'][$name]['sha256'], hash_file('sha256', $path))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
            throw new Failure('Archive part changed or is missing: '.$name);
        }
        $h = Archive::verify($path, Archive::password(Storage::job($job['restore_of'])));
        if ($i === 0) {
            $job['source_header'] = array_diff_key($h, ['entries' => true,'part' => true]);
        } elseif (array_diff_key($h, ['entries' => true,'part' => true]) !== $job['source_header']) {
            throw new Failure('Archive parts belong to different backup sets.');
        }
        if ($h['part'] !== $i + 1) {
            throw new Failure('Archive part order is invalid.');
        }
        $rollbackBytes = 0;
        RecoveryDatabase::transaction(static function () use ($job, $name, $h, &$rollbackBytes) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
            Support::query($wpdb->prepare('DELETE FROM '.Support::identifier(self::index($job)).' WHERE part=%s', $name));
            foreach ($h['entries'] as $entry => $meta) {
                if (!in_array(explode('/', $entry)[0], $job['components'], true)) {
                    continue;
                }
                if (str_starts_with($entry, 'other/') && in_array(substr($entry, 6), ['advanced-cache.php','object-cache.php','db.php','sunrise.php','maintenance.php','fatal-error-handler.php'], true)) {
                    throw new Failure('Automatic restore of early-load drop-ins is disabled for safety. Deselect Other wp-content; restore these host-specific files manually after checking dependencies.');
                }
                $destination = self::target($entry);
                if ($meta['type'] === 'file' && $destination !== null && is_file($destination)) {
                    $rollbackBytes += filesize($destination);
                }
                if (false === $wpdb->insert(self::index($job), ['path_hash' => hash('sha256', $entry),'path' => $entry,'part' => $name,'metadata' => Support::json($meta)])) {
                    throw new Failure('Duplicate archive paths or restore index write failure.');
                }
            }
        });
        $job['rollback_bytes'] = ($job['rollback_bytes'] ?? 0) + $rollbackBytes;
        $job['files'] += (int)count($h['entries']);
        $job['bytes'] += array_sum(array_column($h['entries'], 'size'));
        $job['verify_index']++;
        $job['progress'] = 10;
        Storage::log($job, 'Restore validation passed: part '.($i + 1));
    }
    private static function records(array $job, int $limit = 25, bool $reverse = false): array
    {
        global $wpdb;
        $op = $reverse ? '<' : '>';
        $direction = $reverse ? 'DESC' : 'ASC';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM '.Support::identifier(self::index($job)).' WHERE id '.$op.' %d ORDER BY id '.$direction.' LIMIT %d', (int)$job['cursor'], $limit), ARRAY_A);
        if ($wpdb->last_error || !is_array($rows)) {
            throw new Failure('Restore index read failed.');
        } return $rows;
    }
    private static function stageStep(array &$job): void
    {
        $rows = self::records($job, 20);
        $dir = Storage::directory($job['id']).'/stage';
        if (!$rows) {
            $job['phase'] = in_array('database', $job['components'], true) ? 'restore_database' : 'restore_files';
            $job['cursor'] = 0;
            return;
        }
        foreach ($rows as $record) {
            $name = Support::relative($record['path']);
            $meta = json_decode($record['metadata'], true, 32, JSON_THROW_ON_ERROR);
            $target = $dir.'/'.$name;
            if ($meta['type'] === 'directory') {
                if (!wp_mkdir_p($target)) {
                    throw new Failure('Cannot stage a directory.');
                }
            } else {
                Support::requireSpace(Storage::root(), $meta['size']);
                if (!wp_mkdir_p(dirname($target))) {
                    throw new Failure('Cannot create stage directory.');
                }
                $zip = new \ZipArchive();
                if ($zip->open(Storage::directory($job['restore_of']).'/'.$record['part']) !== true) {
                    throw new Failure('Cannot open restore archive.');
                }
                $password = Archive::password(Storage::job($job['restore_of']));
                if ($password !== '') {
                    $zip->setPassword($password);
                }
                $input = $zip->getStream($name);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                $output = fopen($target.'.building', 'wb');
                if (!$input || !$output) {
                    if ($input) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        fclose($input);
                    } if ($output) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        fclose($output);
                    } $zip->close();
                    throw new Failure('Cannot stage archive file.');
                }
                $written = stream_copy_to_stream($input, $output);
                fflush($output);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                fclose($input);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                fclose($output);
                $zip->close();
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                if ($written !== $meta['size'] || !hash_equals($meta['sha256'], hash_file('sha256', $target.'.building')) || !rename($target.'.building', $target)) {
                    throw new Failure('Restore stage checksum/write failure.');
                }
                if (str_starts_with($name, 'mu-plugins/') && substr_count($name, '/') === 1 && str_ends_with(strtolower($name), '.php')) {
                    Support::guardedPhp((string)file_get_contents($target), Storage::root().'/recovery-mode.json');
                }
            }
            $job['cursor'] = (int)$record['id'];
        }
        $job['progress'] = 30;
        Storage::log($job, 'Staging validated files: entry '.$job['cursor']);
    }
    private static function databaseStep(array &$job): void
    {
        $deadline = microtime(true) + 2;
        do {
            self::databaseBatch($job);
            Storage::save($job);
        } while ($job['phase'] === 'restore_database' && microtime(true) < $deadline);
    }
    private static function databaseBatch(array &$job): void
    {
        global $wpdb;
        $dir = Storage::directory($job['id']).'/stage/database';
        if (!isset($job['db_restore'])) {
            $schema = Support::read($dir.'/schema.json');
            $datadir = $wpdb->get_var('SELECT @@datadir');
            if (defined('SS_BACKUP_DATABASE_LOCAL') && SS_BACKUP_DATABASE_LOCAL === true && is_string($datadir) && is_dir($datadir)) {
                Support::requireSpace($datadir, ($job['bytes'] ?? 0) * 4);
            } else {
                $job['warnings']['database_space'] = 'Database storage capacity is managed by the database host; its free disk space cannot be measured by PHP. Verify quota before recovery.';
            }
            if (($schema['prefix'] ?? '') !== $wpdb->prefix || !$schema['tables'] || count($schema['tables']) > 2000) {
                throw new Failure('Database prefix differs or schema is invalid. Cross-prefix/site migration is intentionally not performed.');
            }
            $tables = [];
            foreach ($schema['tables'] as $name => $table) {
                if (!str_starts_with($name, $wpdb->prefix) || !preg_match('/\A[a-f0-9]{64}(?:-[0-9]{6})?\.ndjson(?:\.gz)?\z/D', $table['file'] ?? '')) {
                    throw new Failure('Unsafe database table or row filename.');
                }
                if (isset($table['row_format']) && $table['row_format'] !== 'stream-v1') {
                    throw new Failure('Unsupported database row format.');
                }
                $table['files'] = $table['files'] ?? [$table['file']];
                if (!$table['files'] || count($table['files']) > 100000) {
                    throw new Failure('Invalid database segment list.');
                }
                foreach ($table['files'] as $segment) {
                    if (!is_string($segment) || !preg_match('/\A[a-f0-9]{64}(?:-[0-9]{6})?\.ndjson(?:\.gz)?\z/D', $segment)) {
                        throw new Failure('Unsafe database segment filename.');
                    }
                }
                $stage = 'ssbr_'.$job['id'].'_'.substr(hash('sha256', $name), 0, 16);
                $rollback = 'ssbu_'.$job['id'].'_'.substr(hash('sha256', $name), 0, 16);
                $table = array_merge($table, ['stage' => $stage,'rollback' => $rollback,'original_exists' => self::exists($name)]);
                Database::stageDefinition($table['create'], $name, $stage);
                $tables[$name] = $table;
            }
            $job['db_restore'] = ['timezone' => $schema['timezone'] ?? null,'tables' => $tables,'index' => 0,'position' => 0,'rows' => 0,'segment' => 0,'created' => false];
            Storage::save($job);
        }
        $db = &$job['db_restore'];
        $names = array_keys($db['tables']);
        if ($db['index'] >= count($names)) {
            $job['phase'] = 'restore_files';
            $job['cursor'] = 0;
            return;
        }
        $name = $names[$db['index']];
        $table = $db['tables'][$name];
        $checkpoint = self::index($job).'_rows';
        Support::query('CREATE TABLE IF NOT EXISTS '.Support::identifier($checkpoint).' (table_hash char(64) PRIMARY KEY, position bigint unsigned NOT NULL, segment int unsigned NOT NULL DEFAULT 0, rows_done bigint unsigned NOT NULL, stream_state longtext NULL) ENGINE=InnoDB');
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
        $previous = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.Support::identifier($checkpoint).' WHERE table_hash=%s', hash('sha256', $name)), ARRAY_A);
        if ($wpdb->last_error) {
            throw new Failure('Database restore checkpoint read failed.');
        }
        if (!$db['created']) {
            if (!$previous || !self::exists($table['stage'])) {
                Support::query('DROP TABLE IF EXISTS '.Support::identifier($table['stage']));
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
                Support::query($wpdb->prepare('DELETE FROM '.Support::identifier($checkpoint).' WHERE table_hash=%s', hash('sha256', $name)));
                Support::query(Database::stageDefinition($table['create'], $name, $table['stage']));
                $previous = null;
            }
            $db['created'] = true;
            Storage::save($job);
        }
        if ($previous && ((int)$previous['position'] !== $db['position'] || (int)$previous['segment'] !== ($db['segment'] ?? 0))) {
            $db['position'] = (int)$previous['position'];
            $db['segment'] = (int)$previous['segment'];
            $db['rows'] = (int)$previous['rows_done'];
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        $segment = $db['segment'] ?? 0;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local checkpoint streams, atomic rename and private permissions require direct filesystem operations; failures are checked.
        $file = SnapshotWriter::readSegment($dir.'/'.$table['files'][$segment]);
        if (!$file || fseek($file, $db['position']) !== 0) {
            throw new Failure('Cannot resume staged database rows.');
        }
        $rows = [];
        $size = 0;
        while (count($rows) < 1000 && $size < min(2097152, max(131072, intdiv(Support::memoryAvailable(), 12))) && ($line = Support::databaseLine($file, ($table['row_format'] ?? null) === 'stream-v1' ? 1048576 : 16777216)) !== false) {
            if (!str_ends_with($line, "\n")) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                fclose($file);
                throw new Failure('Database row exceeds the automatic restore limit (16 MiB encoded), or is truncated.');
            }
            $size += strlen($line);
            $rows[] = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        }
        $position = ftell($file);
        $eof = feof($file);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        fclose($file);
        $streamed = ($table['row_format'] ?? null) === 'stream-v1';
        $streamState = !empty($previous['stream_state']) ? json_decode($previous['stream_state'], true, 64, JSON_THROW_ON_ERROR) : null;
        $cells = self::index($job).'_cells';
        Support::query('CREATE TABLE IF NOT EXISTS '.Support::identifier($cells).' (column_id int unsigned NOT NULL, chunk_index int unsigned NOT NULL, payload longblob NULL, PRIMARY KEY(column_id,chunk_index)) ENGINE=InnoDB');
        // Row insertion, partial cell data and its durable record cursor commit atomically.
        $newRows = RecoveryDatabase::transaction(static function () use ($streamed, $db, $table, $rows, &$streamState, $cells, $checkpoint, $name, $position, $segment) {
            global $wpdb;
            $newRows = $db['rows'] + DatabaseStream::restore($table['stage'], $table['columns'], $rows, $streamState, $cells, $db['timezone'] ?? null, $streamed);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Owned checkpoint identifier is quoted; all cursor/state values use prepare placeholders.
            Support::query($wpdb->prepare('REPLACE INTO '.Support::identifier($checkpoint).' (table_hash,position,segment,rows_done,stream_state) VALUES (%s,%d,%d,%d,%s)', hash('sha256', $name), $position, $segment, $newRows, $streamState === null ? '' : Support::json($streamState)));
            return $newRows;
        });
        $db['position'] = $position;
        $db['rows'] = $newRows;
        if ($eof && $segment + 1 < count($table['files'])) {
            $db['segment'] = $segment + 1;
            $db['position'] = 0;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Trusted discovered/owned identifiers are quoted; cursor/limits are validated integers and row values are prepared or hex literals. Dynamic export/restore SQL is documented in STATIC-ANALYSIS.md.
            Support::query($wpdb->prepare('UPDATE '.Support::identifier($checkpoint).' SET position=0,segment=%d WHERE table_hash=%s', $db['segment'], hash('sha256', $name)));
            return;
        }
        if ($eof) {
            if ($streamState !== null || $db['rows'] !== $table['rows']) {
                throw new Failure('Restored row count differs from the backup manifest.');
            }
            $db['index']++;
            $db['position'] = 0;
            $db['rows'] = 0;
            $db['segment'] = 0;
            $db['created'] = false;
        }
        $job['progress'] = 50;
        Storage::log($job, 'Database staged: '.$name.' — '.$newRows.' rows');
    }
    private static function guard(array &$job): void
    {
        $dir = WPMU_PLUGIN_DIR;
        if (!wp_mkdir_p($dir)) {
            throw new Failure('Cannot install the temporary restore recovery guard.');
        }
        $job['guard_ready'] = false;
        $flag = Storage::root().'/recovery-mode.json';
        $guard = $dir.'/ss-backup-recovery-guard.php';
        $body = "<?php\n/** Temporary SS-Backup recovery guard; inert when the private marker is absent. */\ndefined('ABSPATH') || exit;\n";
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates a PHP string literal for the owned MU guard path/plugin name, never a debug log.
        $body .= '$ss_backup_flag = '.var_export($flag, true).";\n";
        $body .= 'if (!is_file($ss_backup_flag)) { return; }'."\n";
        $body .= '$ss_backup_rest_prefix = '.var_export(wp_parse_url(rest_url('ss-backup/v1/'), PHP_URL_PATH), true).";\n";
        $body .= <<<'GUARD'
add_action('init', static function () use ($ss_backup_rest_prefix) {
    if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) { return; }
    if (defined('DOING_CRON') && DOING_CRON) {
        add_filter('pre_get_ready_cron_jobs', static function () {
            $own = [];
            foreach ((array)_get_cron_array() as $time => $hooks) {
                if ($time <= microtime(true) && isset($hooks['ss_backup_worker'])) {
                    $own[$time]['ss_backup_worker'] = $hooks['ss_backup_worker'];
                }
            }
            return $own;
        });
        return;
    }
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $path = rawurldecode((string)wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    $routeInput = $_GET['rest_route'] ?? '';
    $route = is_string($routeInput) ? trim(wp_unslash($routeInput), '/') : '';
    $ownRoutes = ['ss-backup/v1/state', 'ss-backup/v1/action'];
    if (in_array($route, $ownRoutes, true)) { return; }
    foreach (['state','action'] as $endpoint) {
        if ($path === rtrim((string)$ss_backup_rest_prefix, '/').'/'.$endpoint) { return; }
    }
    if ($script === 'wp-login.php' && in_array($_REQUEST['action'] ?? 'login', ['login','logout'], true)) { return; }
    if ($script === 'admin.php' && ($_GET['page'] ?? '') === 'ss-backup') { return; }
    if ($script === 'admin-post.php' && in_array($_REQUEST['action'] ?? '', ['ss_backup_run','ss_backup_download','ss_backup_import_chunk','ss_backup_oauth_start','ss_backup_oauth_callback'], true)) { return; }
    status_header(503);
    nocache_headers();
    header('Retry-After: 60');
    echo 'SS Vault restore in progress. Retry after recovery completes.';
    echo '<p><a href="'.esc_url(admin_url('admin.php?page=ss-backup')).'">Open SS Vault recovery</a></p>';
    exit;
}, -999999);

GUARD;
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates a PHP string literal for the owned MU guard path/plugin name, never a debug log.
        $body .= "add_filter('pre_option_active_plugins', static function () { return [".var_export(plugin_basename(SS_BACKUP_FILE), true)."]; });\n";
        $body .= "add_filter('pre_option_template', static function () { return '__ss_backup_recovery__'; });\nadd_filter('pre_option_stylesheet', static function () { return '__ss_backup_recovery__'; });\n";
        $body .= "add_action('template_redirect', static function () { if (!is_admin()) { status_header(503); header('Retry-After: 60'); exit('Site recovery in progress.'); } }, -999);\n";
        if (is_file($guard) && !str_contains((string)file_get_contents($guard), 'Temporary SS-Backup recovery guard')) {
            throw new Failure('Recovery guard filename is occupied by another file.');
        }
        Support::write($guard, $body);
        Support::write($flag, Support::json(['id' => $job['id'],'started' => gmdate('c')]));
        $job['mutations_started'] = true;
        $job['rollback_available'] = true;
        Storage::save($job);
        $private = Storage::directory($job['id']) . '/disabled-mu';
        if (!wp_mkdir_p($private)) {
            throw new Failure('Cannot create private must-use recovery snapshots.');
        }
        $indexFile = $private . '/index.json';
        $index = is_file($indexFile) ? Support::read($indexFile) : [];
        foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $name = $entry->getFilename();
            if ($name === 'ss-backup-recovery-guard.php' || !$entry->isFile() || !preg_match('/\.php$/i', $name)) {
                continue;
            }
            if ($entry->isLink()) {
                throw new Failure('Must-use recovery entry is a symlink; disable it manually before restore.');
            }
            $source = $entry->getPathname();
            // Preserve the original only once, including when a completed restore is rolled back.
            if (!isset($index[$name]) && !is_file(Storage::directory($job['id']) . '/pending-mu/' . $name)) {
                $copy = $private . '/' . $name;
                if (!@copy($source, $copy) || !hash_equals(hash_file('sha256', $source), hash_file('sha256', $copy))) {
                    throw new Failure('Cannot snapshot a must-use plugin entrypoint.');
                }
                $index[$name] = ['mode' => fileperms($source) & 0777, 'sha256' => hash_file('sha256', $copy)];
                Support::write($indexFile, Support::json($index));
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            if (!unlink($source)) {
                throw new Failure('Cannot temporarily suspend a must-use plugin entrypoint.');
            }
        }
        if (!is_file($indexFile)) {
            Support::write($indexFile, Support::json($index));
        }
        $job['guard_ready'] = true;
        Storage::save($job);

    }
    private static function target(string $entry): ?string
    {
        [$component,$relative] = explode('/', $entry, 2);
        Support::relative($relative);
        $uploads = wp_get_upload_dir();
        $root = match($component) {
            'uploads' => $uploads['basedir'], 'plugins' => WP_PLUGIN_DIR, 'themes' => WP_CONTENT_DIR.'/themes', 'mu-plugins' => WPMU_PLUGIN_DIR, 'other' => WP_CONTENT_DIR, default => null
        };
        if ($root === null) {
            return null;
        }
        if ($component === 'plugins' && (explode('/', $relative)[0] === basename(rtrim(SS_BACKUP_DIR, '/')))) {
            return null;
        }
        if ($component === 'mu-plugins' && (!str_contains($relative, '/') && preg_match('/\.php$/i', $relative))) {
            return null;
        }
        if ($component === 'other') {
            foreach ([WP_PLUGIN_DIR,WPMU_PLUGIN_DIR,WP_CONTENT_DIR.'/themes',$uploads['basedir']] as $reserved) {
                if (Support::inside(rtrim($root, '/').'/'.$relative, $reserved)) {
                    throw new Failure('Other-content entry overlaps a separately managed component.');
                }
            }
        }
        $path = rtrim($root, '/').'/'.$relative;
        $parent = $path;
        while (Support::inside($parent, $root)) {
            if (is_link($parent)) {
                throw new Failure('Restore destination contains a symlink.');
            } if ($parent === rtrim($root, '/')) {
                break;
            } $parent = dirname($parent);
        }
        return $path;
    }
    private static function filesStep(array &$job): void
    {
        $rows = self::records($job, 15);
        if (!$rows) {
            $job['phase'] = 'restore_commit';
            return;
        }
        if (empty($job['guard_ready'])) {
            self::guard($job);
            $job['mutations_started'] = true;
            $job['rollback_available'] = true;
            Storage::save($job);
        }
        $base = Storage::directory($job['id']);
        foreach ($rows as $record) {
            $target = self::target($record['path']);
            $meta = json_decode($record['metadata'], true, 32, JSON_THROW_ON_ERROR);
            if ($target === null && str_starts_with($record['path'], 'mu-plugins/') && $meta['type'] === 'file') {
                $muName = substr($record['path'], strlen('mu-plugins/'));
                if (!str_contains($muName, '/') && $muName !== 'ss-backup-recovery-guard.php' && preg_match('/\.php$/i', $muName)) {
                    $pending = $base . '/pending-mu/' . $muName;
                    if (!wp_mkdir_p(dirname($pending)) || !@copy($base . '/stage/' . $record['path'], $pending)) {
                        throw new Failure('Cannot stage a must-use entrypoint for final activation.');
                    }
                }
            }
            if ($target !== null) {
                $undo = $base.'/undo/'.hash('sha256', $record['path']).'.json';
                $copy = $base.'/rollback/'.$record['path'];
                if (!is_file($undo)) {
                    if (($meta['type'] === 'file' && is_dir($target)) || ($meta['type'] === 'directory' && is_file($target))) {
                        throw new Failure('A restore file/directory conflicts with the destination.');
                    }
                    $existed = file_exists($target);
                    if ($existed && $meta['type'] === 'file') {
                        if (!wp_mkdir_p(dirname($copy)) || !@copy($target, $copy) || !hash_equals(hash_file('sha256', $target), hash_file('sha256', $copy))) {
                            throw new Failure('Cannot create the pre-restore file rollback copy.');
                        }
                    }
                    wp_mkdir_p(dirname($undo));
                    Support::write($undo, Support::json(['target' => $target,'existed' => $existed,'type' => $meta['type'],'copy' => $copy,'sha256' => $existed && $meta['type'] === 'file' ? hash_file('sha256', $copy) : null,'mode' => $existed ? (fileperms($target) & 0777) : null,'mtime' => $existed ? filemtime($target) : null]));
                }
                if ($meta['type'] === 'directory') {
                    if (!wp_mkdir_p($target)) {
                        throw new Failure('Cannot restore directory.');
                    }
                } else {
                    if (!wp_mkdir_p(dirname($target))) {
                        throw new Failure('Cannot create restore destination directory.');
                    }
                    Support::requireSpace(dirname($target), $meta['size']);
                    Support::replaceFile($base.'/stage/'.$record['path'], $target, $meta['sha256'], ((int)($meta['mode'] ?? 0644) & 0755) | 0600, $job['id']);
                    if (isset($meta['mtime'])) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        @touch($target, (int)$meta['mtime']);
                    }
                }
            }
            $job['cursor'] = (int)$record['id'];
        }
        $job['progress'] = 75;
        Storage::log($job, 'Restoring selected files: entry '.$job['cursor']);
    }
    private static function exists(string $table): bool
    {
        global $wpdb;
        $value = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($wpdb->last_error) {
            throw new Failure('Cannot inspect database recovery state.');
        } return $value === $table;
    }
    private static function commit(array &$job): void
    {
        global $wpdb;
        if (in_array('database', $job['components'], true) && empty($job['db_committed'])) {
            self::guard($job);
            $job['mutations_started'] = true;
            $job['rollback_available'] = true;
            Storage::save($job);
            $tables = $job['db_restore']['tables'];
            $rename = [];
            foreach ($tables as $name => $table) {
                if ((self::exists($table['rollback']) || (empty($table['original_exists']) && self::exists($name))) && !self::exists($table['stage'])) {
                    continue;
                }
                if (!self::exists($table['stage'])) {
                    throw new Failure('Database stage is missing; inspect recovery state.');
                }
                if ($name === $wpdb->options) {
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
                    $predicate = Support::runtimePredicate();
                    Support::query('DELETE FROM '.Support::identifier($table['stage']).' WHERE '.$predicate);
                    // Copy within the database: cron or own runtime values can themselves be huge.
                    Support::query('INSERT INTO '.Support::identifier($table['stage']).' (option_name,option_value,autoload) SELECT option_name,option_value,\'no\' FROM '.Support::identifier($name).' WHERE '.$predicate);
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
                    $plugins = $wpdb->get_var('SELECT option_value FROM '.Support::identifier($table['stage'])." WHERE option_name='active_plugins'");
                    $plugins = is_string($plugins) && is_serialized($plugins) ? @unserialize($plugins, ['allowed_classes' => false]) : [];
                    $plugins = is_array($plugins) ? array_values(array_filter($plugins, 'is_string')) : [];
                    $plugins[] = plugin_basename(SS_BACKUP_FILE);
                    $plugins = array_values(array_unique($plugins));
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
                    Support::query($wpdb->prepare('INSERT INTO '.Support::identifier($table['stage']).' (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)', 'active_plugins', maybe_serialize($plugins), 'yes'));
                }
                if (self::exists($name)) {
                    $rename[] = Support::identifier($name).' TO '.Support::identifier($table['rollback']);
                }
                $rename[] = Support::identifier($table['stage']).' TO '.Support::identifier($name);
            }
            if ($rename) {
                Support::query('RENAME TABLE '.implode(', ', $rename));
            }
            $job['db_committed'] = true;
            Storage::save($job);
            wp_cache_flush();
        }
        if (!empty($job['db_committed'])) {
            Plugin::schedule();
        }
        self::activateMu($job, false);
        $marker = Storage::root().'/recovery-mode.json';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        if (is_file($marker) && !unlink($marker)) {
            throw new Failure('Cannot clear the recovery marker. Correct private storage permissions, then resume.');
        }
        self::finishMu($job);
        $job['status'] = 'complete';
        $job['progress'] = 100;
        Storage::log($job, 'Selected components restored. Pre-restore rollback copies are retained until explicitly discarded. Files use merge semantics; files absent from the archive are not removed.');
    }
    public static function rollback(string $id): array
    {
        return Storage::lock(static function () use ($id) {
            $job = Storage::job($id);
            $active = Storage::active();
            if ($active && $active['id'] !== $id) {
                throw new Failure('Another operation is active.');
            }
            if ($job['kind'] !== 'restore' || empty($job['rollback_available'])) {
                throw new Failure('No rollback snapshot is available.');
            }
            self::guard($job);
            $job['phase'] = 'rollback_files';
            $job['status'] = 'running';
            $job['cursor'] = PHP_INT_MAX;
            unset($job['error']);
            Storage::save($job);
            Storage::activateJob($job);
            Plugin::wake();
            return Storage::publicJob($job);
        });
    }
    private static function rollbackStep(array &$job): void
    {
        if (empty($job['guard_ready'])) {
            self::guard($job);
        }
        $rows = self::records($job, 20, true);
        $base = Storage::directory($job['id']);
        foreach ($rows as $record) {
            $path = $base.'/undo/'.hash('sha256', $record['path']).'.json';
            if (is_file($path)) {
                $undo = Support::read($path);
                $target = self::target($record['path']);
                if ($target === null || $target !== $undo['target']) {
                    throw new Failure('Rollback target changed. Stop and inspect the recovery journal.');
                }
                if ($undo['type'] === 'directory') {
                    if (!$undo['existed'] && is_dir($target)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        @rmdir($target);
                    }
                } elseif ($undo['existed']) {
                    if (!is_file($undo['copy']) || empty($undo['sha256']) || !hash_equals($undo['sha256'], hash_file('sha256', $undo['copy']))) {
                        throw new Failure('Rollback snapshot checksum changed or is absent. Stop and inspect the recovery copy.');
                    }
                    Support::replaceFile($undo['copy'], $target, $undo['sha256'], (int)($undo['mode'] ?? 0644), $job['id']);
                    if (isset($undo['mtime'])) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        @touch($target, (int)$undo['mtime']);
                    }
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                } elseif (is_file($target) && !unlink($target)) {
                    throw new Failure('Cannot remove newly restored file.');
                }
            }
            $job['cursor'] = (int)$record['id'];
        }
        if ($rows) {
            Storage::log($job, 'Rolling files back: entry '.$job['cursor']);
            return;
        }
        if (!empty($job['db_restore']['tables'])) {
            $rename = [];
            foreach ($job['db_restore']['tables'] as $name => $table) {
                if (empty($table['original_exists']) && !self::exists($table['stage']) && self::exists($name)) {
                    Support::query('RENAME TABLE '.Support::identifier($name).' TO '.Support::identifier($table['stage']));
                }
                if (self::exists($table['rollback'])) {
                    if (self::exists($table['stage'])) {
                        throw new Failure('Recovery table name conflict.');
                    } $rename[] = Support::identifier($name).' TO '.Support::identifier($table['stage']);
                    $rename[] = Support::identifier($table['rollback']).' TO '.Support::identifier($name);
                }
            }
            if ($rename) {
                Support::query('RENAME TABLE '.implode(', ', $rename));
                wp_cache_flush();
            }
        }
        self::activateMu($job, true);
        $marker = Storage::root().'/recovery-mode.json';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        if (is_file($marker) && !unlink($marker)) {
            throw new Failure('Cannot clear the recovery marker. Correct private storage permissions, then resume.');
        }
        self::finishMu($job);
        $job['status'] = 'complete';
        $job['phase'] = 'rolled_back';
        $job['db_committed'] = false;
        $job['rollback_available'] = false;
        Storage::log($job, 'Pre-restore data reinstated.');
    }
    private static function activateMu(array $job, bool $rollback): void
    {
        $base = Storage::directory($job['id']);
        $original = is_file($base.'/disabled-mu/index.json') ? Support::read($base.'/disabled-mu/index.json') : [];
        $pending = [];
        foreach (glob($base.'/pending-mu/*') ?: [] as $file) {
            if (preg_match('/\.php$/i', $file)) {
                $pending[basename($file)] = $file;
            }
        }
        if ($rollback) {
            foreach ($pending as $name => $file) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local checkpoint streams, atomic rename and private permissions require direct filesystem operations; failures are checked.
                if (!isset($original[$name]) && is_file(WPMU_PLUGIN_DIR.'/'.$name) && !unlink(WPMU_PLUGIN_DIR.'/'.$name)) {
                    throw new Failure('Cannot remove restored MU entrypoint.');
                }
            }
        }
        $plan = [];
        foreach ($original as $name => $meta) {
            $file = $base.'/disabled-mu/'.Support::relative($name);
            if (!hash_equals($meta['sha256'], hash_file('sha256', $file))) {
                throw new Failure('Must-use rollback snapshot changed.');
            }
            $plan[$name] = ['source' => $file,'sha256' => $meta['sha256'],'mode' => $meta['mode']];
        }
        if (!$rollback) {
            foreach ($pending as $name => $file) {
                $plan[$name] = ['source' => $file,'sha256' => hash_file('sha256', $file),'mode' => 0644];
            }
        }
        Support::write($base.'/mu-activation.json', Support::json($plan));
        foreach ($plan as $name => $meta) {
            $raw = file_get_contents($meta['source']);
            Support::write(WPMU_PLUGIN_DIR.'/'.Support::relative($name), Support::guardedPhp($raw, Storage::root().'/recovery-mode.json'));
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local checkpoint streams, atomic rename and private permissions require direct filesystem operations; failures are checked.
            chmod(WPMU_PLUGIN_DIR.'/'.$name, $meta['mode']);
        }
    }
    private static function finishMu(array $job): void
    {
        $file = Storage::directory($job['id']).'/mu-activation.json';
        if (!is_file($file)) {
            return;
        }
        foreach (Support::read($file) as $name => $meta) {
            $raw = file_get_contents($meta['source']);
            if (!hash_equals($meta['sha256'], hash('sha256', $raw))) {
                throw new Failure('MU activation source changed.');
            }
            Support::write(WPMU_PLUGIN_DIR.'/'.Support::relative($name), $raw);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local checkpoint streams, atomic rename and private permissions require direct filesystem operations; failures are checked.
            chmod(WPMU_PLUGIN_DIR.'/'.$name, $meta['mode']);
        }
    }
    public static function discard(string $id): void
    {
        Storage::lock(static function () use ($id) {
            if (Storage::active()) {
                throw new Failure('Finish the active operation first.');
            } $job = Storage::job($id);
            if ($job['kind'] !== 'restore') {
                throw new Failure('Not a restore journal.');
            }
            foreach ($job['db_restore']['tables'] ?? [] as $table) {
                foreach (['stage','rollback'] as $key) {
                    Support::query('DROP TABLE IF EXISTS '.Support::identifier($table[$key]));
                }
            }
            Support::query('DROP TABLE IF EXISTS '.Support::identifier(self::index($job)));
            Support::query('DROP TABLE IF EXISTS '.Support::identifier(self::index($job).'_rows'));
            Support::query('DROP TABLE IF EXISTS '.Support::identifier(self::index($job).'_cells'));
            Storage::remove($id);
        });
    }
}
