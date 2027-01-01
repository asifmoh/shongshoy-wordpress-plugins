<?php

/**
 * Plugin Name: SS Vault — Easy Backup & Restore
 * Description: Independent, component-based WordPress backups with verified archives, recovery and Google Drive / Microsoft OneDrive storage.
 * Version: 3.0.0-rc.1
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Author: SS Vault Contributors
 * License: GPL-2.0-or-later
 * Text Domain: ss-backup
 */

namespace SSBackup;

defined('ABSPATH') || exit;
define('SS_BACKUP_VERSION', '3.0.0-rc.1');
define('SS_BACKUP_FILE', __FILE__);
define('SS_BACKUP_DIR', __DIR__ . '/');
$ss_backup_modules = ['Support', 'Settings', 'Storage', 'Database', 'WorkerLease', 'Capacity', 'Archive', 'DatabaseStream', 'SnapshotWriter', 'NativeDump', 'OnlineDatabase', 'SharedDatabase', 'RecoveryDatabase', 'AsyncWorker', 'Cloud', 'Transfer', 'Backup', 'Restore', 'Health', 'Plugin'];
// Check the complete module set before loading any class; a partial FTP update must not fatal the public site.
foreach ($ss_backup_modules as $ss_backup_module) {
    if (!is_readable(SS_BACKUP_DIR.'src/'.$ss_backup_module.'.php')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-error"><p>'.esc_html('SS Vault installation is incomplete. Upload and replace the complete plugin ZIP, then reactivate it. Existing private backups are preserved.').'</p></div>';
        });
        register_activation_hook(__FILE__, static function () {
            wp_die(esc_html('SS Vault installation is incomplete. Install the complete ZIP before activation.'));
        });
        return;
    }
}
foreach ($ss_backup_modules as $ss_backup_module) {
    require_once __DIR__ . '/src/' . $ss_backup_module . '.php';
}
register_activation_hook(__FILE__, [Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [Plugin::class, 'deactivate']);
add_action('plugins_loaded', [Plugin::class, 'boot']);
