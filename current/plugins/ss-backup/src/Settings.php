<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Settings
{
    public static function defaults(): array
    {
        return ['components' => ['database','uploads','plugins','themes','mu-plugins','other'], 'backup_mode' => 'shared', 'database_engine' => 'auto', 'schedule' => 'manual', 'retention' => 5, 'part_mb' => 128, 'exclude' => ['cache','upgrade','upgrade-temp-backup'], 'destinations' => [], 'notify_email' => '', 'storage_path' => ''];
    }
    public static function password(): string
    {
        $box = get_option('ss_backup_archive_key', '');
        return $box ? (string)Support::open($box, 'archive-password')['password'] : '';
    }
    public static function get(): array
    {
        $raw = get_option('ss_backup_settings', []);
        return array_merge(self::defaults(), is_array($raw) ? $raw : []);
    }
    public static function save(array $input): array
    {
        Support::requireAdmin();
        // Allow first-run repair when the default private location is unavailable.
        try {
            Storage::root();
        } catch (Failure $e) {
            if (is_dir(Storage::candidate(self::get()['storage_path']))) {
                throw new Failure('Existing storage cannot be safely inspected. Repair its permissions before changing the path.');
            }
            if (empty($input['storage_path'])) {
                throw $e;
            }
            return self::saveLocked($input);
        }
        return Storage::lock(static fn () => self::saveLocked($input));
    }
    private static function saveLocked(array $input): array
    {
        Support::requireAdmin();
        $out = self::get();
        $out['components'] = Support::selected($input['components'] ?? $out['components']);
        if (isset($input['backup_mode'])) {
            if (!in_array($input['backup_mode'], ['shared','online'], true)) { throw new Failure('Choose Shared hosting or Online snapshot.'); }
            $out['backup_mode'] = $input['backup_mode'];
        }
        if (isset($input['database_engine'])) {
            if (!in_array($input['database_engine'], ['auto','native','php'], true)) {
                throw new Failure('Choose Auto, Native or PHP for the database engine.');
            }
            $out['database_engine'] = $input['database_engine'];
        }
        if (isset($input['schedule'])) {
            if (!in_array($input['schedule'], ['manual','hourly','twicedaily','daily','ss_backup_weekly'], true)) {
                throw new Failure('Invalid schedule.');
            } $out['schedule'] = $input['schedule'];
        }
        foreach (['retention' => [1,100], 'part_mb' => [16,1024]] as $key => $range) {
            if (isset($input[$key])) {
                $out[$key] = max($range[0], min($range[1], (int)$input[$key]));
            }
        }
        if (isset($input['exclude'])) {
            $lines = is_array($input['exclude']) ? $input['exclude'] : preg_split('/\R/', (string)$input['exclude']);
            $out['exclude'] = [];
            foreach (array_slice($lines, 0, 100) as $line) {
                $line = trim((string)$line, ' /');
                if ($line !== '') {
                    $out['exclude'][] = Support::relative($line);
                }
            }
        }
        if (isset($input['destinations'])) {
            $out['destinations'] = array_values(array_intersect(['google','microsoft'], (array)$input['destinations']));
        }
        if (isset($input['notify_email'])) {
            $out['notify_email'] = sanitize_email($input['notify_email']);
        }
        if (isset($input['storage_path'])) {
            $path = trim((string)$input['storage_path']);
            if ($path !== $out['storage_path'] && is_dir(Storage::candidate($out['storage_path'])) && Storage::active()) {
                throw new Failure('Finish the active job before changing storage.');
            }
            if ($path !== $out['storage_path'] && Storage::hasBackups()) {
                throw new Failure('Storage contains backups. Move/export them before changing its path.');
            }
            $out['storage_path'] = $path;
            Storage::validateRoot(Storage::candidate($path));
        }
        if (!empty($input['backup_password']) || !empty($input['clear_archive_password'])) {
            if (Storage::active()) {
                throw new Failure('Finish the active job before changing archive encryption.');
            }
            $password = (string)($input['backup_password'] ?? '');
            if ($password !== '' && (strlen($password) < 12 || strlen($password) > 256)) {
                throw new Failure('Use an archive password between 12 and 256 bytes.');
            }
            if ($password !== '' && (!method_exists('ZipArchive', 'isEncryptionMethodSupported') || !\ZipArchive::isEncryptionMethodSupported(\ZipArchive::EM_AES_256, true))) {
                throw new Failure('This server does not support ZIP AES-256 encryption.');
            }
            if ($password !== '') {
                $box = Support::seal(['password' => $password], 'archive-password');
                update_option('ss_backup_archive_key', $box, false);
                if (get_option('ss_backup_archive_key') !== $box) {
                    throw new Failure('Archive password could not be persisted. Encryption settings were not saved.');
                }
            } elseif (!empty($input['clear_archive_password'])) {
                delete_option('ss_backup_archive_key');
                if (get_option('ss_backup_archive_key', '') !== '') {
                    throw new Failure('Archive password could not be removed.');
                }
            }
        }
        update_option('ss_backup_settings', $out, false);
        if (get_option('ss_backup_settings') !== $out) {
            throw new Failure('Settings could not be saved.');
        }
        Plugin::schedule();
        return $out;
    }
}
