<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Backup
{
    public static function create(array $components, bool $scheduled = false): array
    {
        return Storage::lock(static function () use ($components, $scheduled) {
            if (Storage::active()) {
                throw new Failure('A backup or restore is already active.');
            }
            if (!class_exists('ZipArchive')) {
                throw new Failure('Install PHP ZipArchive before creating backups.');
            }
            $components = Support::selected($components);
            $settings = Settings::get();
            if (in_array('database', $components, true)) {
                Capacity::check((($settings['backup_mode'] ?? 'shared') === 'shared' ? 67108864 : Capacity::database(OnlineDatabase::engine($settings['database_engine']))), 'Database capture');
            }
            $id = bin2hex(random_bytes(16));
            $path = Storage::directory($id);
            if (!wp_mkdir_p($path)) {
                throw new Failure('Cannot create job directory.');
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            } @chmod($path, 0700);
            Storage::prepareControl($id);
            $job = ['id' => $id,'db_export_version' => 4,'kind' => 'backup','status' => 'running','phase' => in_array('database', $components, true) ? 'database' : 'scan','created_at' => gmdate('c'),'components' => $components,'settings' => $settings,'files' => 0,'bytes' => 0,'parts' => [],'remote' => [],'warnings' => ['consistency' => 'Online InnoDB snapshot: normal post edits can continue. Avoid plugin/schema updates during capture. Files have a separate capture window.'],'progress' => 1,'scheduled' => $scheduled,'message' => 'Preparing selected components'];
            if (($settings['backup_mode'] ?? 'shared') === 'shared') { $job['warnings']['consistency'] = 'Shared hosting: resumable rolling export across short transactions. Normal post edits may continue; this is not an atomic database snapshot. Avoid schema/plugin updates.'; }
            if (Settings::password() !== '') {
                $job['archive_secret'] = Support::seal(['password' => Settings::password()], 'backup:'.$id);
            }
            if (!in_array('database', $components, true)) {
                $job['warnings']['consistency'] = 'Files are captured and verified over a time window. Keep selected files stable; no database snapshot is selected.';
            }
            Storage::save($job);
            Storage::activateJob($job);
            delete_option('ss_backup_emergency');
            Plugin::wake();
            return Storage::publicJob($job);
        });
    }
    public static function tick(): ?array
    {
        // Closed ZIP-stream cycles and path caches must not accumulate in a long CLI/background run.
        gc_collect_cycles();
        clearstatcache(true);
        return Storage::lock(static function () {
            $job = Storage::active();
            if (!$job) {
                return null;
            }
            if ($job['status'] !== 'running') {
                if (in_array($job['status'], ['complete','cancelled'], true) || ($job['kind'] === 'upload' && $job['status'] === 'failed')) {
                    Storage::release($job['id']);
                }
                return Storage::publicJob($job);
            }
            if (!empty($job['next_attempt']) && $job['next_attempt'] > time()) {
                Plugin::wake();
                return Storage::publicJob($job);
            }
            if (in_array($job['kind'], ['backup','upload'], true) && Storage::cancelRequested($job['id'])) {
                $job['status'] = 'cancelled';
                $job['message'] = $job['kind'] === 'upload' ? 'Cloud transfer cancelled. Completed local backup retained.' : 'Backup cancelled. Verified local archive parts, if any, retained.';
                Storage::freeReserve($job['id']);
                try { self::cleanSnapshot($job); }
                catch (Failure $error) { $job['warnings']['cleanup'] = $error->getMessage().' Delete this cancelled job to retry cleanup.'; }
                Storage::save($job);
                if ($job['kind'] === 'upload') { Transfer::sync($job); }
                Storage::release($job['id']);
                return Storage::publicJob($job);
            }
            $job['heartbeat'] = time();
            Storage::save($job);
            self::watch($job['id']);
            try {
                if ($job['kind'] === 'upload') {
                    Transfer::step($job);
                    $job['cloud_attempts'] = 0;
                    unset($job['next_attempt']);
                } elseif ($job['kind'] === 'restore') {
                    Restore::step($job);
                    $job['cloud_attempts'] = 0;
                    unset($job['next_attempt']);
                } else {
                    switch ($job['phase']) {
                        case 'database':
                        case 'database_verify':
                            if (($job['settings']['backup_mode'] ?? 'online') === 'shared') { SharedDatabase::step($job); }
                            else { OnlineDatabase::snapshot($job); }
                            break;
                        case 'scan': Archive::scanStep($job);
                            break;
                        case 'archive': Archive::buildStep($job);
                            break;
                        case 'seal': Archive::sealStep($job);
                            break;
                        case 'recover_local': self::recoverLocal($job);
                            break;
                        case 'cloud': Cloud::step($job);
                            $job['cloud_attempts'] = 0;
                            unset($job['next_attempt']);
                            break;
                        case 'complete': self::complete($job);
                            break;
                        case 'import_verify': Plugin::importStep($job);
                            break;
                        default: throw new Failure('Unknown job phase.');
                    }
                }
            } catch (\Throwable $e) {
                // Discard speculative cursors. File undo records and SQL checkpoints
                // are durable separately; replay must start from the last saved job.
                try {
                    $job = Storage::job($job['id']);
                } catch (\Throwable $journalError) {
                    update_option('ss_backup_emergency', ['id' => $job['id'],'error' => 'Worker stopped and private job storage is unavailable. Repair permissions/disk space before recovery.','time' => time()], false);
                    self::$watching = null;
                    throw $journalError;
                }
                if ($job['kind'] === 'backup' && $job['status'] === 'complete') {
                    $job['warnings']['post_completion'] = $e->getMessage();
                } elseif ($e instanceof Cancelled) {
                    $job['status'] = 'cancelled';
                    $job['message'] = $e->getMessage();
                    Storage::freeReserve($job['id']);
                    try { self::cleanSnapshot($job); }
                    catch (Failure $error) { $job['warnings']['cleanup'] = $error->getMessage().' Delete this cancelled job to retry cleanup.'; }
                } elseif ($e instanceof CloudFailure && $e->retryable && ($job['cloud_attempts'] ?? 0) < 5) {
                    $job['cloud_attempts'] = ($job['cloud_attempts'] ?? 0) + 1;
                    $job['next_attempt'] = time() + max($e->delay, min(3600, 30 * (2 ** $job['cloud_attempts'])) + random_int(0, 15));
                    Storage::log($job, 'Cloud retry '.$job['cloud_attempts'].' scheduled for '.gmdate('c', $job['next_attempt']).'. Local archive retained.');
                } else {
                    $job['status'] = 'failed';
                    $job['error'] = substr($e->getMessage(), 0, 600);
                    try {
                        Storage::log($job, 'Stopped: '.$job['error']);
                    } catch (\Throwable $failure) {
                        update_option('ss_backup_emergency', ['id' => $job['id'],'error' => $job['error'].' Job storage is unavailable.','time' => time()], false);
                    }
                    self::notify($job);
                }
            }
            try {
                Storage::save($job);
            } catch (\Throwable $failure) {
                update_option('ss_backup_emergency', ['id' => $job['id'],'error' => $failure->getMessage(),'time' => time()], false);
                throw $failure;
            }
            if ($job['kind'] === 'upload') { Transfer::sync($job); }
            self::$watching = null;
            if ($job['status'] === 'complete' || $job['status'] === 'cancelled' || ($job['kind'] === 'upload' && $job['status'] === 'failed')) {
                Storage::release($job['id']);
            } elseif ($job['status'] === 'running') {
                Plugin::wake();
            }
            return Storage::publicJob($job);
        });
    }
    public static function resume(string $id): array
    {
        return Storage::lock(static function () use ($id) {
            $job = Storage::job($id);
            $active = Storage::active();
            if ($active && $active['id'] !== $id) {
                throw new Failure('Another job is active.');
            }
            if ($job['status'] === 'running') {
                $heartbeat = (int)($job['heartbeat'] ?? strtotime($job['updated_at'] ?? $job['created_at']));
                if (time() - $heartbeat < 120) {
                    throw new Failure('Worker is still recent. Wait two minutes before recovering an interrupted job.');
                }
                $job['status'] = 'failed';
            }
            if ($job['status'] !== 'failed') {
                throw new Failure('Only failed jobs can be resumed.');
            }
            if ($job['kind'] === 'restore' && !empty($job['db_committed']) && !in_array($job['phase'], ['restore_commit','rollback_files'], true)) {
                throw new Failure('Database swap already completed. Review recovery instructions instead of blindly repeating this restore.');
            }
            if ($job['kind'] === 'backup' && ($job['settings']['backup_mode'] ?? 'online') !== 'shared' && in_array($job['phase'], ['database','database_verify'], true)) {
                $path = Storage::directory($job['id']).'/database';
                if (is_dir($path)) {
                    Storage::removeTree($path);
                }
                unset($job['db'],$job['database_manifest'],$job['database_table_names']);
                $job['phase'] = 'database';
                $job['db_export_version'] = 4;
                unset($job['database_attempts']);
                $job['settings']['database_engine'] = Settings::get()['database_engine'];
            }
            if ($job['kind'] === 'backup' && $job['phase'] === 'cloud' && !empty($job['parts'])) {
                $job['phase'] = 'recover_local'; $job['recover_part'] = 0;
            }
            $job['status'] = 'running';
            delete_option('ss_backup_emergency');
            $job['cloud_attempts'] = 0;
            foreach (array_keys($job) as $key) {
                if (str_starts_with($key, 'download_failed_') || $key === 'download_provider') {
                    unset($job[$key]);
                }
            }
            unset($job['error'], $job['next_attempt']);
            foreach (['snapshot-progress.json','native-client.cnf','native-error.tmp'] as $file) {
                $path = Storage::directory($id).'/'.$file;
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fixed owned private checkpoint names under a validated job ID, while the worker lock is held.
                if (is_file($path)) { unlink($path); }
            }
            Storage::prepareControl($id);
            Storage::save($job);
            Storage::activateJob($job);
            Plugin::wake();
            return Storage::publicJob($job);
        });
    }
    private static function recoverLocal(array &$job): void
    {
        $names = array_keys($job['parts']);
        $index = $job['recover_part'] ?? 0;
        if ($index >= count($names)) {
            $job['phase'] = 'complete'; $job['local_verified'] = true;
            unset($job['uploads'], $job['upload_verified']);
            return;
        }
        $name = $names[$index]; $meta = $job['parts'][$name];
        $path = Storage::directory($job['id']).'/'.$name;
        if (!is_file($path) || filesize($path) !== $meta['size'] || !hash_equals($meta['sha256'], hash_file('sha256', $path))) { throw new Failure('The legacy local backup is incomplete. Locate/import every original ZIP part; metadata alone cannot recreate missing archives.'); }
        $header = Archive::verify($path, Archive::password($job));
        if ($header['id'] !== $job['id'] || $header['total_parts'] !== count($names) || $header['part'] !== $index + 1) { throw new Failure('The legacy archive set is incomplete or mismatched.'); }
        $job['recover_part'] = $index + 1;
        Storage::log($job, 'Recovering verified local archive '.$job['recover_part'].' / '.count($names));
    }

    public static function cancel(string $id): array
    {
        $current = Storage::job($id);
        if (in_array($current['kind'], ['backup','upload'], true) && $current['status'] === 'running') {
            try {
                return self::finishCancel($id);
            } catch (WorkerBusy $busy) {
                Storage::requestCancel($id);
                $public = Storage::publicJob($current);
                $public['message'] = 'Cancellation requested. The worker will stop at its next safe boundary.';
                return $public;
            }
        }
        return self::finishCancel($id);
    }
    private static function finishCancel(string $id): array
    {
        return Storage::lock(static function () use ($id) {
            $job = Storage::job($id);
            if ($job['kind'] === 'restore' && !empty($job['mutations_started'])) {
                throw new Failure('Restore changed local data. Roll it back before cancelling.');
            }
            if ($job['status'] === 'complete') {
                throw new Failure('Completed jobs cannot be cancelled.');
            }
            $job['status'] = 'cancelled';
            $job['message'] = $job['kind'] === 'upload' ? 'Cloud transfer cancelled. Completed local backup retained.' : 'Backup cancelled. Verified local archive parts, if any, retained.';
            Storage::freeReserve($id);
            try { self::cleanSnapshot($job); }
            catch (Failure $error) { $job['warnings']['cleanup'] = $error->getMessage().' Delete this cancelled job to retry cleanup.'; }
            Storage::save($job);
            if ($job['kind'] === 'upload') { Transfer::sync($job); }
            Storage::release($id);
            return Storage::publicJob($job);
        });
    }
    private static function cleanSnapshot(array $job): void
    {
        if ($job['kind'] !== 'backup') {
            return;
        }
        // Cancel stops work. Already verified ZIPs are user recovery data, never temporary cleanup.
        $keep = array_merge(['job.json','activity.log','cancel.request','manifest.json'], array_keys($job['parts'] ?? []));
        foreach (new \FilesystemIterator(Storage::directory($job['id']), \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!in_array($entry->getFilename(), $keep, true)) {
                Storage::removeTree($entry->getPathname());
            }
        }
    }
    private static ?string $watching = null;
    private static bool $registered = false;
    private static string $reserve = '';
    private static function watch(string $id): void
    {
        self::$watching = $id;
        if (self::$reserve === '') { self::$reserve = str_repeat('x', 262144); }
        if (self::$registered) {
            return;
        } self::$registered = true;
        register_shutdown_function(static function () {
            $id = self::$watching;
            $e = error_get_last();
            self::$reserve = '';
            if (!$id || !$e || !in_array($e['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true)) {
                return;
            }
            $error = 'Worker interrupted by a PHP resource or fatal error. Correct the cause, then resume.';
            try {
                $j = Storage::job($id);
                if ($j['status'] === 'running') {
                    $j['status'] = 'failed';
                    $j['error'] = $error;
                    Storage::save($j);
                }
            } catch (\Throwable $ignored) {
            }
            // A fatal may interrupt an open read/restore transaction. Commit diagnostics independently.
            global $wpdb;
            try {
                $wpdb->query('ROLLBACK');
                update_option('ss_backup_emergency', ['id' => $id,'error' => $error,'time' => time()], false);
            } catch (\Throwable $ignored) {
                error_log('SS Vault worker interrupted: '.$id);
            }
        });
    }
    private static function complete(array &$job): void
    {
        $job['status'] = 'complete';
        $job['progress'] = 100;
        $job['local_available'] = true;
        Storage::log($job, 'Backup complete. Every archive part passed SHA-256 verification.');
        Support::write(Storage::directory($job['id']).'/manifest.json', Support::json(Storage::publicJob($job)));
        Storage::save($job); // Commit success before nonessential cleanup/notifications.
        self::cleanupTemporary($job);
        Storage::freeReserve($job['id']);
        self::notify($job);
        if (!empty($job['settings']['destinations']) && empty($job['uploads'])) {
            try { Transfer::queueLocked($job); }
            catch (\Throwable $error) { $job['warnings']['cloud_queue'] = $error->getMessage().' Local backup is complete; retry cloud from the library.'; }
        }
        $complete = array_values(array_filter(Storage::list(0), static fn ($j) => $j['kind'] === 'backup' && $j['status'] === 'complete' && $j['id'] !== $job['id'] && ($j['local_available'] ?? true)));
        foreach (array_slice($complete, max(0, $job['settings']['retention'] - 1)) as $old) {
            if (isset($old['warnings']['cloud_queue']) || (!empty($old['cloud_job']) && ($old['cloud_status']['status'] ?? '') !== 'complete')) { continue; }
            try { Storage::deleteLocal($old['id']); }
            catch (Failure $e) { $job['warnings']['retention_'.$old['id']] = $e->getMessage(); }
        }
    }
    public static function cleanupTemporary(array &$job): void
    {
        try {
            // Temporary database and inventory data are not retained outside the verified archives.
            foreach (['database','inventory.ndjson'] as $name) {
                $path = Storage::directory($job['id']).'/'.$name;
                if (file_exists($path)) {
                    Storage::removeTree($path);
                }
            }
            foreach (glob(Storage::directory($job['id']).'/directory-*.ndjson') ?: [] as $list) {
                Storage::removeTree($list);
            }
            unset($job['warnings']['cleanup']);
        } catch (\Throwable $error) { $job['warnings']['cleanup'] = $error->getMessage(); }
    }
    private static function notify(array $job): void
    {
        $email = Settings::get()['notify_email'];
        if (!$email) {
            return;
        }
        wp_mail($email, 'SS-Backup: '.$job['status'], 'Job '.$job['id']."\n".($job['error'] ?? $job['message']));
    }
}
