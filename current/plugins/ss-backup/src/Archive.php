<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Archive
{
    public static function password(array $job): string
    {
        return empty($job['archive_secret']) ? '' : (string)Support::open($job['archive_secret'], 'backup:'.$job['id'])['password'];
    }
    public const MARKER = '__ss_backup__/manifest.json';
    public static function roots(array $job): array
    {
        $upload = wp_get_upload_dir();
        $roots = [];
        foreach ($job['components'] as $component) {
            $path = match($component) {
                'database' => Storage::directory($job['id']).'/database',
                'uploads' => $upload['basedir'] ?? '', 'plugins' => WP_PLUGIN_DIR,
                'themes' => WP_CONTENT_DIR.'/themes', 'mu-plugins' => WPMU_PLUGIN_DIR, 'other' => WP_CONTENT_DIR,
                default => '',
            };
            if ($component === 'uploads' && !empty($upload['error'])) {
                throw new Failure('Uploads directory is unavailable.');
            }
            if (is_dir($path) && !is_link($path)) {
                $roots[$component] = realpath($path);
            } elseif (in_array($component, ['database','uploads','plugins','themes'], true)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
                throw new Failure('Required component directory is missing: '.$component);
            }
        }
        return $roots;
    }
    public static function excluded(string $path, string $component, array $job): bool
    {
        if (is_link($path)) {
            return true;
        }
        $rel = ltrim(substr($path, strlen(rtrim(WP_CONTENT_DIR, '/'))), '/');
        foreach ($job['settings']['exclude'] as $exclude) {
            if ($rel === $exclude || str_starts_with($rel, $exclude.'/')) {
                return true;
            }
        }
        if ($component === 'other') {
            $uploads = wp_get_upload_dir();
            foreach ([$uploads['basedir'] ?? '', WP_PLUGIN_DIR, WP_CONTENT_DIR.'/themes', WPMU_PLUGIN_DIR] as $reserved) {
                if ($reserved !== '' && Support::inside($path, $reserved)) {
                    return true;
                }
            }
        }
        return false;
    }
    private static function directoryList(string $path, string $list): void
    {
        if (is_file($list)) {
            return;
        }
        $input = opendir($path);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
        $output = fopen($list.'.building', 'wb');
        if (!$input || !$output) {
            throw new Failure('Cannot create a stable directory inventory.');
        }
        $deadline = microtime(true) + 5;
        $buffer = '';
        try {
            while (($name = readdir($input)) !== false) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                if (!(defined('WP_CLI') && WP_CLI) && microtime(true) > $deadline) {
                    throw new Failure('Directory listing exceeded the browser work budget. Resume using WP-CLI.');
                }
                $buffer .= Support::json($name)."\n";
                if (strlen($buffer) >= 16384) {
                    Support::requireSpace(Storage::root(), strlen($buffer));
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                    if (fwrite($output, $buffer) !== strlen($buffer)) {
                        throw new Failure('Cannot write stable directory inventory.');
                    }$buffer = '';
                }
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            if (($buffer !== '' && fwrite($output, $buffer) !== strlen($buffer)) || !fflush($output)) {
                throw new Failure('Cannot flush directory inventory.');
            }
        } finally {
            closedir($input);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            fclose($output);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
        if (!rename($list.'.building', $list)) {
            throw new Failure('Cannot commit stable directory inventory.');
        }
    }
    public static function scanStep(array &$job): void
    {
        $dir = Storage::directory($job['id']);
        if (($job['scan_version'] ?? 0) < 2) {
            unset($job['scan'],$job['roots']);
            $job['files'] = 0;
            $job['bytes'] = 0;
            $job['scan_version'] = 2;
        }
        if (!isset($job['scan'])) {
            $job['roots'] = self::roots($job);
            $stack = [];
            foreach ($job['roots'] as $component => $path) {
                $stack[] = ['component' => $component,'relative' => '','index' => 0];
            }
            $job['scan'] = ['stack' => $stack,'position' => 0];
        }
        $state = &$job['scan'];
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        $fp = fopen($dir.'/inventory.ndjson', 'c+b');
        if (!$fp || !ftruncate($fp, $state['position']) || fseek($fp, $state['position']) !== 0) {
            throw new Failure('Cannot resume the file inventory.');
        }
        $processed = 0;
        $handles = [];
        $deadline = microtime(true) + 5;
        try {
            while ($state['stack'] && $processed < 200 && microtime(true) < $deadline) {
                $last = count($state['stack']) - 1;
                $frame = &$state['stack'][$last];
                $path = $job['roots'][$frame['component']].($frame['relative'] !== '' ? '/'.$frame['relative'] : '');
                if (count($state['stack']) > 128 || is_link($path)) {
                    throw new Failure('Unsafe or excessively deep source directory.');
                }
                $signature = [filemtime($path),filectime($path)];
                if (isset($frame['signature']) && $frame['signature'] !== $signature) {
                    throw new Failure('Directory changed during inventory. Retry while file writes are paused.');
                }
                $frame['signature'] = $signature;
                $key = $frame['component'].'|'.$path;
                $list = $dir.'/directory-'.hash('sha256', $key).'.ndjson';
                self::directoryList($path, $list);
                if (!isset($handles[$key])) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                    $handles[$key] = fopen($list, 'rb');
                    if (!$handles[$key] || fseek($handles[$key], $frame['list_position'] ?? 0) !== 0) {
                        throw new Failure('Cannot resume stable directory inventory.');
                    }
                }
                $handle = $handles[$key];
                $line = fgets($handle);
                $entry = $line === false ? false : json_decode($line, true, 16, JSON_THROW_ON_ERROR);
                $frame['list_position'] = ftell($handle);
                if ($entry === false) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                    fclose($handle);
                    unset($handles[$key]);
                    unset($frame);
                    array_pop($state['stack']);
                    continue;
                }
                $frame['index']++;
                $processed++;
                $component = $frame['component'];
                $relative = ltrim($frame['relative'].'/'.$entry, '/');
                $absolute = $job['roots'][$component].'/'.$relative;
                if (self::excluded($absolute, $component, $job)) {
                    $job['warnings']['skipped_symlinks_or_exclusions'] = true;
                    unset($frame);
                    continue;
                }
                if (!is_readable($absolute)) {
                    throw new Failure('Selected file is unreadable: '.$component.'/'.$relative);
                }
                $isDir = is_dir($absolute);
                if (!$isDir && !is_file($absolute)) {
                    throw new Failure('Unsupported special file in selected source.');
                }
                $record = ['component' => $component,'relative' => Support::relative($relative),'type' => $isDir ? 'directory' : 'file','size' => $isDir ? 0 : filesize($absolute),'mtime' => filemtime($absolute),'mode' => (fileperms($absolute) & 0777)];
                $line = Support::json($record)."\n";
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                if (fwrite($fp, $line) !== strlen($line)) {
                    throw new Failure('File inventory write failed.');
                }
                if (!$isDir) {
                    $job['files']++;
                    $job['bytes'] += $record['size'];
                    $job['largest_file'] = max($job['largest_file'] ?? 0, $record['size']);
                }
                if ($isDir) {
                    unset($frame);
                    $state['stack'][] = ['component' => $component,'relative' => $relative,'index' => 0];
                } else {
                    unset($frame);
                }
            }
            if (!fflush($fp)) {
                throw new Failure('File inventory flush failed.');
            } $state['position'] = ftell($fp);
        } finally {
            foreach ($handles as $handle) {
                if (is_resource($handle)) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                    fclose($handle);
                }
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            fclose($fp);
        }
        Storage::log($job, 'Inventory: '.$job['files'].' files selected');
        $job['progress'] = 35;
        if (!$state['stack']) {
            Capacity::check((int)ceil($job['bytes'] * 1.1) + max($job['largest_file'] ?? 0, min($job['settings']['part_mb'] * 1048576, 16777216)) + 67108864, 'ZIP packaging');
            $job['phase'] = 'archive';
            $job['archive'] = ['offset' => 0,'part' => 1,'processed' => 0];
        }
    }
    public static function buildStep(array &$job): void
    {
        $dir = Storage::directory($job['id']);
        $state = &$job['archive'];
        $index = $state['part'];
        $name = sprintf('ss-backup-%s-part-%04d.zip', $job['id'], $index);
        $path = $dir.'/'.$name;
        $metaPath = $dir.'/index-'.$index.'.json';
        $entries = is_file($metaPath) ? Support::read($metaPath) : [];
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) {
            throw new Failure('Cannot open backup archive.');
        }
        $password = self::password($job);
        if ($password !== '') {
            $zip->setPassword($password);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        $fp = fopen($dir.'/inventory.ndjson', 'rb');
        if (!$fp || fseek($fp, $state['offset']) !== 0) {
            $zip->close();
            throw new Failure('Cannot resume archive inventory.');
        }
        $count = 0;
        $metadataLimit = max(32768, min(1048576, intdiv(Support::memoryAvailable(), 16)));
        $entryLimit = max(128, min(5000, intdiv(Support::memoryAvailable(), 32768)));
        $metadataBytes = is_file($metaPath) ? (int)filesize($metaPath) : 2;
        $bytes = array_sum(array_column($entries, 'size'));
        $limit = $job['settings']['part_mb'] * 1048576;
        if (!(defined('WP_CLI') && WP_CLI)) {
            $limit = min($limit, ($job['database_engine'] ?? '') === 'shared-gzip' ? 134217728 : 16777216);
        }
        $eof = false;
        try {
            while ($count < 50) {
                $before = ftell($fp);
                $line = fgets($fp);
                if ($line === false) {
                    if (!feof($fp)) {
                        throw new Failure('Inventory read failed.');
                    } $eof = true;
                    break;
                }
                $record = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
                $relative = Support::relative($record['relative']);
                $entry = $record['component'].'/'.$relative;
                $source = $job['roots'][$record['component']].'/'.$relative;
                Support::requireSpace(Storage::root(), (is_file($path) ? (int)filesize($path) : 0) + (int)ceil($record['size'] * 1.01) + 1048576);
                if ($entries && !isset($entries[$entry]) && ($bytes + $record['size'] > $limit || count($entries) >= $entryLimit || $metadataBytes + strlen($entry) + 256 > $metadataLimit)) {
                    fseek($fp, $before);
                    $state['part']++;
                    break;
                }
                if (is_link($source) || realpath($source) !== $source || !Support::inside($source, $job['roots'][$record['component']])) {
                    throw new Failure('Source path changed after inventory. Restart the backup.');
                }
                if ($record['type'] === 'directory') {
                    // A failed tick may already have committed this directory before its job cursor saved.
                    // libzip rejects addEmptyDir twice, so replay must recognize the existing directory.
                    $existing = $zip->statName(rtrim($entry, '/').'/');
                    $ok = $existing !== false ? $existing['size'] === 0 : $zip->addEmptyDir($entry);
                    $hash = '';
                } else {
                    clearstatcache(true, $source);
                    if (!is_file($source) || filesize($source) !== $record['size'] || filemtime($source) !== $record['mtime']) {
                        throw new Failure('Source changed during backup: '.$entry.'. Retry in a quiet/maintenance window.');
                    }
                    $hash = hash_file('sha256', $source);
                    if (!$hash) {
                        throw new Failure('Cannot hash source file.');
                    }
                    $ok = $zip->addFile($source, $entry);
                    if ($ok) {
                        $zip->setCompressionName($entry, str_ends_with($entry, '.ndjson.gz') ? \ZipArchive::CM_STORE : \ZipArchive::CM_DEFLATE, 1);
                    }
                }
                if (!$ok) {
                    throw new Failure(self::failureDetail($zip, 'Cannot add '.$record['type'].' to ZIP', $entry));
                }
                if ($password !== '' && $record['type'] === 'file' && !$zip->setEncryptionName($entry, \ZipArchive::EM_AES_256)) {
                    throw new Failure('Archive file encryption failed.');
                }
                if (!isset($entries[$entry])) {
                    $metadataBytes += strlen($entry) + 256;
                    $bytes += $record['size'];
                }
                $entries[$entry] = ['type' => $record['type'],'size' => $record['size'],'sha256' => $hash,'mtime' => $record['mtime'],'mode' => $record['mode']];
                $count++;
                $state['processed']++;
            }
            if (!$zip->close()) {
                throw new Failure(self::failureDetail($zip, 'Archive commit failed', $name));
            }
            Support::write($metaPath, Support::json($entries));
            $state['offset'] = ftell($fp);
        } catch (\Throwable $e) {
            try { @$zip->close(); } catch (\Throwable $ignored) {}
            throw $e;
        } finally {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            fclose($fp);
        }
        $job['progress'] = min(75, 40 + (int)(35 * $state['processed'] / max(1, $job['files'])));
        Storage::log($job, 'Archiving part '.$index.' — '.$state['processed'].' entries');
        if ($eof) {
            $job['phase'] = 'seal';
            $job['seal_index'] = 1;
            $job['part_count'] = $entries ? $index : $index - 1;
            if (!$job['part_count']) {
                throw new Failure('No files were selected for the archive.');
            }
        }
    }
    private static function failureDetail(\ZipArchive $zip, string $stage, string $entry = ''): string
    {
        return $stage.'; entry='.substr($entry, 0, 220).'; zip_status='.$zip->status.'; system_status='.$zip->statusSys.'; detail='.substr($zip->getStatusString(), 0, 160).'.';
    }
    public static function probe(): string
    {
        $base = Storage::root().'/.zip-probe-'.bin2hex(random_bytes(12));
        $zip = new \ZipArchive();
        $opened = false;
        try {
            Support::write($base.'.source', 'SS Vault ZIP filesystem probe');
            $code = $zip->open($base.'.zip', \ZipArchive::CREATE | \ZipArchive::EXCL);
            if ($code !== true) { throw new Failure('Private ZIP probe open failed; code='.(int)$code); }
            $opened = true;
            if (!$zip->addEmptyDir('probe') || !$zip->addFile($base.'.source', 'probe/source.txt')) {
                throw new Failure(self::failureDetail($zip, 'Private ZIP probe add failed'));
            }
            if (!$zip->close()) { throw new Failure(self::failureDetail($zip, 'Private ZIP probe commit failed')); }
            $opened = false;
            if ($zip->open($base.'.zip', \ZipArchive::CHECKCONS) !== true) { throw new Failure('Private ZIP probe reopen failed.'); }
            $opened = true;
            if ($zip->getFromName('probe/source.txt') !== 'SS Vault ZIP filesystem probe') { throw new Failure('Private ZIP probe readback mismatch.'); }
            return 'Private ZIP create, add directory/file, close, reopen and exact readback passed. libzip '.\ZipArchive::LIBZIP_VERSION;
        } finally {
            if ($opened) { try { $zip->close(); } catch (\Throwable $ignored) {} }
            foreach ([$base.'.source', $base.'.zip'] as $owned) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Only this random owned private probe is removed.
                if (is_file($owned) && !unlink($owned)) { throw new Failure('Cannot remove private ZIP probe.'); }
            }
        }
    }
    public static function sealStep(array &$job): void
    {
        $index = $job['seal_index'];
        $dir = Storage::directory($job['id']);
        if ($index > $job['part_count']) {
            $job['phase'] = 'complete';
            $job['local_verified'] = true;
            Backup::cleanupTemporary($job); // All parts are verified; cloud retries need only ZIPs.
            return;
        }
        $name = sprintf('ss-backup-%s-part-%04d.zip', $job['id'], $index);
        $entries = Support::read($dir.'/index-'.$index.'.json');
        $header = ['format' => 'SS-Backup/3','id' => $job['id'],'created_at' => $job['created_at'],'source_url' => home_url('/'),'db_prefix' => $GLOBALS['wpdb']->prefix,'components' => $job['components'],'part' => $index,'total_parts' => $job['part_count'],'entries' => $entries];
        Support::requireSpace(Storage::root(), (int)filesize($dir.'/'.$name) + strlen(Support::json($header)) + 1048576);
        $zip = new \ZipArchive();
        if ($zip->open($dir.'/'.$name) !== true) {
            throw new Failure('Cannot seal ZIP archive.');
        }
        if (self::password($job) !== '') {
            $zip->setPassword(self::password($job));
        }
        $ok = $zip->addFromString(self::MARKER, Support::json($header));
        if (self::password($job) !== '') {
            $ok = $ok && $zip->setEncryptionName(self::MARKER, \ZipArchive::EM_AES_256);
        }
        if (!$ok || !$zip->close()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain diagnostic exception, JSON encoded or HTML escaped at its sink; the part filename is internally generated.
            throw new Failure(self::failureDetail($zip, 'Cannot seal archive manifest', $name));
        }
        unset($entries, $header, $zip); // Do not retain a second manifest while verification decodes it.
        self::verify($dir.'/'.$name, self::password($job));
        $job['parts'][$name] = ['size' => filesize($dir.'/'.$name),'sha256' => hash_file('sha256', $dir.'/'.$name)];
        $job['seal_index']++;
        $job['progress'] = 80;
        Storage::log($job, 'Verified archive part '.$index.' / '.$job['part_count']);
    }
    public static function verify(string $path, string $password = ''): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CHECKCONS) !== true) {
            throw new Failure('ZIP consistency check failed.');
        }
        try {
            if ($password !== '') {
                $zip->setPassword($password);
            }
            $stat = $zip->statName(self::MARKER);
            if (!$stat || $stat['size'] > 16777216) {
                throw new Failure('Missing or oversized backup manifest.');
            }
            if ($stat['size'] * 8 + 1048576 > Support::memoryAvailable()) { throw new Failure('Archive metadata exceeds available PHP memory. Increase PHP memory for this existing archive, or create a new backup with smaller parts.'); }
            $raw = $zip->getFromName(self::MARKER);
            if (!is_string($raw)) {
                throw new Failure('Archive password is missing/incorrect, or the manifest is unreadable.');
            }
            $header = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            if (!in_array($header['format'] ?? '', ['SS-Backup/1', 'SS-Backup/2', 'SS-Backup/3'], true) || !is_array($header['entries'] ?? null) || count($header['entries']) > 5000 || $zip->numFiles !== count($header['entries']) + 1) {
                throw new Failure('Invalid backup manifest or unexpected ZIP entries.');
            }
            Support::id($header['id']);
            if ($header['components'] !== Support::selected($header['components'])) {
                throw new Failure('Invalid or duplicate backup components.');
            }
            if (!is_int($header['part']) || !is_int($header['total_parts']) || $header['part'] < 1 || $header['total_parts'] < $header['part'] || $header['total_parts'] > 100000) {
                throw new Failure('Invalid archive part sequence.');
            }
            $seen = [];
            for ($i = 0;$i < $zip->numFiles;$i++) {
                $entry = $zip->statIndex($i);
                $name = rtrim($entry['name'], '/');
                if ($entry['name'] === self::MARKER) {
                    continue;
                }
                Support::relative($name);
                if (!str_contains($name, '/') || str_ends_with($name, '/')) {
                    throw new Failure('Archive entry must be inside a component directory.');
                }
                if (isset($seen[$name]) || !isset($header['entries'][$name]) || !in_array(explode('/', $name)[0], $header['components'], true)) {
                    throw new Failure('Unexpected or duplicate archive path.');
                } $seen[$name] = true;
                $zip->getExternalAttributesIndex($i, $opsys, $attributes);
                if ((($attributes >> 16) & 0170000) === 0120000) {
                    throw new Failure('Symlinks cannot be restored.');
                }
                $meta = $header['entries'][$name];
                if (!is_array($meta) || !is_int($meta['size'] ?? null) || $meta['size'] < 0 || !is_int($meta['mtime'] ?? null) || !is_int($meta['mode'] ?? null) || $meta['mode'] < 0 || $meta['mode'] > 0777) {
                    throw new Failure('Invalid archive file metadata.');
                }
                if (($meta['type'] ?? '') === 'directory') {
                    if (!str_ends_with($entry['name'], '/') || $meta['size'] !== 0 || $entry['size'] !== 0) {
                        throw new Failure('Invalid directory entry.');
                    } continue;
                }
                if (($meta['type'] ?? '') !== 'file' || $entry['size'] !== $meta['size'] || !preg_match('/\A[a-f0-9]{64}\z/D', $meta['sha256'] ?? '')) {
                    throw new Failure('Invalid file manifest.');
                }
                $stream = $zip->getStream($entry['name']);
                if (!$stream) {
                    throw new Failure('Cannot read ZIP entry.');
                }
                $ctx = hash_init('sha256');
                $bytes = hash_update_stream($ctx, $stream);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                fclose($stream);
                if ($bytes !== $meta['size'] || !hash_equals($meta['sha256'], hash_final($ctx))) {
                    throw new Failure('Backup checksum failed: '.$name);
                }
            }
            return $header;
        } finally {
            $zip->close();
        }
    }
}
