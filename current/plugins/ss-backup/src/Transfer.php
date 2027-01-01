<?php
namespace SSBackup;
defined('ABSPATH') || exit;

/** Cloud jobs reference a completed local set; they never own or clean its archives. */
final class Transfer
{
    public static function retry(string $backupId): array
    {
        return Storage::lock(static function () use ($backupId) {
            if (Storage::active()) { throw new Failure('Finish the current operation first.'); }
            $backup = Storage::job($backupId);
            $backup['settings']['destinations'] = Settings::get()['destinations'];
            return Storage::publicJob(self::queueLocked($backup));
        });
    }
    public static function queueLocked(array &$backup): array
    {
        if ($backup['kind'] !== 'backup' || $backup['status'] !== 'complete' || !$backup['parts']) { throw new Failure('Cloud upload requires a completed backup.'); }
        $active = Storage::active();
        if ($active && $active['id'] !== $backup['id']) { throw new Failure('Another operation is active.'); }
        $existing = !empty($backup['cloud_job']) ? Storage::job($backup['cloud_job']) : null;
        $covered = true;
        foreach ($backup['settings']['destinations'] ?? [] as $provider) {
            foreach ($backup['parts'] as $name => $meta) { if (empty($backup['remote'][$provider][$name]['id'])) { $covered = false; } }
        }
        if ($existing && $existing['status'] === 'complete' && $covered) { return $existing; }
        foreach ($backup['parts'] as $name => $meta) {
            $path = Storage::directory($backup['id']).'/'.$name;
            if (!is_file($path) || filesize($path) !== $meta['size'] || !hash_equals($meta['sha256'], hash_file('sha256', $path))) { throw new Failure('A local archive is missing or changed. Restore/import it before retrying upload.'); }
        }
        $settings = $backup['settings'];
        if (empty($settings['destinations'])) { throw new Failure('No cloud destination was selected for this backup.'); }
        $id = $existing['id'] ?? bin2hex(random_bytes(16));
        if (!wp_mkdir_p(Storage::directory($id))) { throw new Failure('Cannot create the cloud transfer journal.'); }
        $job = $existing ?? ['id' => $id, 'kind' => 'upload', 'backup_id' => $backup['id'], 'created_at' => gmdate('c'), 'parts' => $backup['parts'], 'settings' => $settings, 'remote' => $backup['remote'] ?? [], 'components' => $backup['components']];
        $job['settings']['destinations'] = $settings['destinations'];
        $job['status'] = 'running';
        $job['phase'] = 'cloud';
        $job['progress'] = 0;
        $job['cloud_attempts'] = 0;
        unset($job['error'], $job['next_attempt']);
        Storage::prepareControl($id);
        Storage::log($job, 'Cloud transfer queued. The completed local backup remains available.');
        Storage::save($job);
        $backup['cloud_job'] = $id;
        Storage::save($backup);
        Storage::activateJob($job);
        Plugin::wake();
        return $job;
    }
    public static function step(array &$job): void
    {
        Cloud::step($job);
        if ($job['phase'] === 'complete') {
            $job['status'] = 'complete';
            $job['progress'] = 100;
            Storage::freeReserve($job['id']);
            Storage::log($job, 'Selected cloud transfers complete. Local archives retained.');
        }
    }
    public static function sync(array &$job): void
    {
        try {
            self::syncCatalogue($job);
            unset($job['warnings']['cloud_catalogue']);
        } catch (\Throwable $error) {
            $job['warnings']['cloud_catalogue'] = 'Cloud receipt remains in this transfer journal; source catalogue update failed: '.$error->getMessage();
            Storage::save($job);
        }
    }
    private static function syncCatalogue(array $job): void
    {
        $backup = Storage::job($job['backup_id']);
        if ($backup['kind'] !== 'backup' || $backup['status'] !== 'complete') { throw new Failure('The source backup catalogue is unavailable.'); }
        $backup['remote'] = $job['remote'] ?? [];
        $backup['cloud_job'] = $job['id'];
        $backup['cloud_status'] = ['status' => $job['status'], 'message' => $job['message'] ?? '', 'error' => $job['error'] ?? '', 'updated_at' => gmdate('c')];
        Storage::save($backup);
    }
}
