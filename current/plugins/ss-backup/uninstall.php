<?php

/** Backups and recovery journals are deliberately preserved on uninstall. */
defined('WP_UNINSTALL_PLUGIN') || exit;
wp_clear_scheduled_hook('ss_backup_scheduled');
wp_clear_scheduled_hook('ss_backup_worker');
// Explicit opt-in removes configuration, never backup files or recovery data.
if (defined('SS_BACKUP_DELETE_SETTINGS') && SS_BACKUP_DELETE_SETTINGS === true) {
    foreach (['ss_backup_settings','ss_backup_cloud','ss_backup_schedule_error', 'ss_backup_archive_key'] as $ss_backup_key) {
        delete_option($ss_backup_key);
    }
}
