<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Storage
{
    private static ?WorkerLease $lease = null;
    public static function assertLease(bool $force = false): void
    {
        if (self::$lease) { self::$lease->verify($force); }
    }
    public static function candidate(string $configured = ''): string
    {
        if (defined('SS_BACKUP_STORAGE_DIR')) {
            return rtrim(SS_BACKUP_STORAGE_DIR, '/\\');
        }
        if ($configured !== '') {
            return rtrim($configured, '/\\');
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server document-root metadata is canonicalized with realpath and used only to reject public storage; it is never output as HTML or executed.
        $document = trim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $public = ($document !== '' ? realpath($document) : false) ?: realpath(ABSPATH);
        return dirname($public) . '/ss-backup-' . substr(hash('sha256', ABSPATH), 0, 12);
    }
    public static function validateRoot(string $path): void
    {
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) || is_link($path) || str_contains($path, '/..') || str_contains($path, "\0")) {
            throw new Failure('Use an absolute private storage path without symlinks.');
        }
        $existing = $path;
        while (!file_exists($existing) && dirname($existing) !== $existing) {
            $existing = dirname($existing);
        }
        $canonical = realpath($existing);
        if (!$canonical || $canonical !== rtrim($existing, '/')) {
            throw new Failure('Storage ancestors must not be symlinks.');
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server document-root metadata is canonicalized with realpath and used only to reject public storage; it is never output as HTML or executed.
        foreach ([ABSPATH,WP_CONTENT_DIR, $_SERVER['DOCUMENT_ROOT'] ?? ABSPATH] as $public) {
            if (!$public) {
                continue;
            } $root = realpath($public);
            if ($root && Support::inside($path, $root)) {
                throw new Failure('Backup storage must be outside the web document root and WordPress directories. Set a writable private path.');
            }
        }
    }
    public static function root(): string
    {
        $path = self::candidate(Settings::get()['storage_path']);
        self::validateRoot($path);
        if (!is_dir($path) && !wp_mkdir_p($path)) {
            throw new Failure('Cannot create private storage. Configure SS_BACKUP_STORAGE_DIR or a writable private path in Settings.');
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        @chmod($path, 0700);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        if (!is_writable($path)) {
            throw new Failure('Private backup storage is not writable.');
        }
        return $path;
    }
    public static function lock(callable $work)
    {
        $lease = defined('DB_NAME') && class_exists(WorkerLease::class) ? WorkerLease::acquire() : null;
        $previous = self::$lease;
        self::$lease = $lease;
        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            $fp = @fopen(self::root().'/worker.lock', 'ce');
            if (!$fp) {
                throw new Failure('Cannot open the worker lock. Check private storage permissions and disk space.');
            }
            $blocked = 0;
            if (!flock($fp, LOCK_EX | LOCK_NB, $blocked)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct local process-lock handles must be closed explicitly.
                fclose($fp);
                if ($blocked) {
                    throw new WorkerBusy('A backup worker is busy. Try again shortly.');
                }
                throw new Failure('Cannot acquire the worker lock. Check that private storage supports local file locking.');
            }
            try {
                return $work();
            } finally {
                flock($fp, LOCK_UN);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                fclose($fp);
            }
        } finally {
            self::$lease = $previous;
            if ($lease) { $lease->releaseLease(); }
        }
    }
    public static function directory(string $id): string
    {
        return self::root().'/'.Support::id($id);
    }
    public static function job(string $id): array
    {
        return Support::read(self::directory($id).'/job.json');
    }
    public static function save(array $job): void
    {
        self::assertLease(true);
        $job['updated_at'] = gmdate('c');
        try {
            Support::write(self::directory($job['id']).'/job.json', Support::json($job));
        } catch (Failure $error) {
            self::freeReserve($job['id']);
            Support::write(self::directory($job['id']).'/job.json', Support::json($job));
        }
    }
    public static function prepareControl(string $id): void
    {
        Support::write(self::directory($id).'/cancel.request', '0');
        Support::write(self::directory($id).'/control.reserve', str_repeat('R', 1048576));
    }
    public static function freeReserve(string $id): void
    {
        $path = self::directory($id).'/control.reserve';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Free only the fixed owned emergency reserve under a validated private job ID, preserving disk-full recovery.
        if (is_file($path)) { @unlink($path); }
    }
    public static function cancelRequested(string $id): bool
    {
        $path = self::directory($id).'/cancel.request';
        if (!is_file($path)) { return false; }
        $value = file_get_contents($path, false, null, 0, 1);
        return $value !== '0'; // Legacy JSON/empty markers remain cancellation requests.
    }
    public static function requestCancel(string $id): void
    {
        $path = self::directory($id).'/cancel.request';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-place write to an already allocated private cancellation byte; WP_Filesystem cannot provide this ENOSPC-safe invariant.
        $fp = @fopen($path, 'r+b');
        if ($fp) {
            try {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Durable update of one preallocated control byte without allocating/renaming a new file.
                if (fwrite($fp, '1') !== 1 || !fflush($fp) || (function_exists('fsync') && !fsync($fp))) {
                    throw new Failure('Cannot persist cancellation. Check private storage permissions.');
                }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Explicitly close the owned cancellation descriptor.
            } finally { fclose($fp); }
        } else {
            self::freeReserve($id);
            Support::write($path, '1');
        }
    }
    public static function active(): ?array
    {
        $f = self::root().'/active.json';
        if (!is_file($f)) {
            return null;
        } $a = Support::read($f);
        return self::job($a['id']);
    }
    public static function activateJob(array $job): void
    {
        Support::write(self::root().'/active.json', Support::json(['id' => $job['id']]));
    }
    public static function release(string $id): void
    {
        $active = self::active();
        if ($active && $active['id'] === $id) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            if (!unlink(self::root().'/active.json')) {
                throw new Failure('Cannot release the job lock record. Check private storage permissions.');
            }
        }
    }
    public static function hasBackups(): bool
    {
        try {
            return count(glob(self::root().'/*/job.json') ?: []) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }
    public static function list(int $limit = 200): array
    {
        $out = [];
        foreach (glob(self::root().'/*/job.json') ?: [] as $file) {
            try {
                $job = Support::read($file);
                $out[] = self::publicJob($job);
            } catch (\Throwable $e) {
                continue;
            }
        }
        usort($out, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $limit > 0 ? array_slice($out, 0, $limit) : $out;
    }
    public static function publicJob(array $job): array
    {
        if (($job['phase'] ?? '') === 'database' && ($job['status'] ?? '') === 'running') {
            $progress = self::directory($job['id']).'/snapshot-progress.json';
            if (is_file($progress)) {
                try { $job = array_merge($job, Support::read($progress)); } catch (\Throwable $ignored) {}
            }
        }
        if (in_array($job['kind'] ?? '', ['backup','upload'], true) && ($job['status'] ?? '') === 'running' && self::cancelRequested($job['id'])) {
            $job['cancel_requested'] = true;
            $job['message'] = 'Cancellation requested. Finishing the current read safely before cleanup.';
        }
        return array_intersect_key($job, array_flip(['database_export_bytes','database_compressed_bytes','cloud_job','cloud_status','backup_id','local_verified','cancel_requested','database_engine','database_snapshot','snapshot_rows','heartbeat','id','kind','status','phase','created_at','updated_at','components','message','files','bytes','parts','remote','warnings','error','progress','restore_of','rollback_available','local_available','next_attempt']));
    }
    public static function remove(string $id): void
    {
        $active = self::active();
        if ($active && ($active['id'] === $id || ($active['restore_of'] ?? '') === $id || ($active['backup_id'] ?? '') === $id)) {
            throw new Failure('An active operation still needs this backup.');
        }
        self::removeTree(self::directory($id));
    }
    public static function deleteLocal(string $id): void
    {
        $active = self::active();
        if ($active && ($active['id'] === $id || ($active['restore_of'] ?? '') === $id || ($active['backup_id'] ?? '') === $id)) {
            throw new Failure('An active operation still needs this backup.');
        }
        $job = self::job($id);
        if (empty($job['remote'])) {
            self::remove($id);
            return;
        }
        foreach (array_keys($job['parts']) as $name) {
            $verified = false;
            foreach ($job['remote'] as $parts) {
                if (in_array($parts[$name]['verification'] ?? '', ['md5','sha256','readback-sha256'], true)) {
                    $verified = true;
                }
            }
            if (!$verified) {
                throw new Failure('Local copy retained: a cloud copy has only size confirmation. Keep this ZIP or verify remote contents first.');
            }
        }
        foreach (array_keys($job['parts']) as $name) {
            $path = self::directory($id).'/'.$name;
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            if (is_file($path) && !unlink($path)) {
                throw new Failure('Could not delete local archive.');
            }
        }
        $job['local_available'] = false;
        self::save($job);
    }
    public static function removeTree(string $path): void
    {
        self::assertLease();
        if (!Support::inside($path, self::root()) || $path === self::root()) {
            throw new Failure('Refusing unsafe deletion.');
        }
        if (is_link($path) || is_file($path)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            if (!unlink($path)) {
                throw new Failure('Could not remove a private file.');
            } return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $entry) {
            self::removeTree($entry->getPathname());
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only canonical owned private directories; bounded retry and errors are checked.
            if (@rmdir($path)) { return; }
            clearstatcache(true, $path);
            if (!is_dir($path)) { return; }
            usleep(20000);
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain domain error; REST encodes it, dashboard/HTML output escapes it. No raw filesystem path is exposed.
        throw new Failure('Cannot remove private directory '.basename($path).'. Check parent ownership/permissions and files still being written; cleanup can be retried.');
    }
    public static function log(array &$job, string $message): void
    {
        $job['message'] = $message;
        $line = gmdate('c').' '.$message."\n";
        if (file_put_contents(self::directory($job['id']).'/activity.log', $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new Failure('Job log could not be written.');
        }
    }
}
