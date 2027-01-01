<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class Plugin
{
    public static function activate(): void
    {
        if (is_multisite() || PHP_INT_SIZE < 8 || !class_exists('ZipArchive') || !function_exists('openssl_encrypt')) {
            wp_die('SS Vault requires a single-site installation, 64-bit PHP 8.1+, ZipArchive and OpenSSL.');
        }
        add_option('ss_backup_settings', Settings::defaults(), '', false);
        self::schedule();
    }
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('ss_backup_scheduled');
        wp_clear_scheduled_hook('ss_backup_worker');
    }
    public static function boot(): void
    {
        AsyncWorker::boot();
        add_filter('cron_schedules', static function ($s) {
            $s['ss_backup_weekly'] = ['interval' => 604800,'display' => 'SS Vault weekly'];
            return $s;
        });
        add_action('ss_backup_scheduled', static function () {
            try {
                Backup::create(Settings::get()['components'], true);
                delete_option('ss_backup_schedule_error');
            } catch (WorkerBusy $e) {
                update_option('ss_backup_schedule_error', 'A scheduled backup could not start while another request held the lock. Check the last successful backup and retry when idle.', false);
            } catch (\Throwable $e) {
                update_option('ss_backup_schedule_error', sanitize_text_field($e->getMessage()), false);
            }
        });
        add_action('ss_backup_worker', [self::class,'worker']);
        add_action('init', static function () {
            try {
                $j = Storage::active();
                if ($j && $j['status'] === 'running') {
                    self::wake();
                }
            } catch (\Throwable $e) {/* Setup errors are shown in the plugin screen. */
            }
        }, 99);
        add_action('admin_menu', static function () {
            add_menu_page('SS Vault — Easy Backup & Restore', 'SS Vault', 'manage_options', 'ss-backup', [self::class,'page'], 'dashicons-cloud-saved', 58);
        });
        add_action('admin_enqueue_scripts', [self::class,'assets']);
        add_action('rest_api_init', [self::class,'routes']);
        add_action('admin_post_ss_backup_download', [self::class,'download']);
        add_action('admin_post_ss_backup_import_chunk', [self::class,'importChunk']);
        add_action('admin_post_ss_backup_oauth_start', [Cloud::class,'connect']);
        add_action('admin_post_ss_backup_oauth_callback', [Cloud::class,'oauthCallback']);
        if (defined('WP_CLI') && WP_CLI) {
            self::cli();
        }
    }
    public static function schedule(): void
    {
        wp_clear_scheduled_hook('ss_backup_scheduled');
        $schedule = Settings::get()['schedule'];
        if ($schedule === 'ss_backup_weekly') {
            add_filter('cron_schedules', static function ($s) {
                $s['ss_backup_weekly'] = ['interval' => 604800,'display' => 'SS Vault weekly'];
                return $s;
            });
        }
        if ($schedule !== 'manual') {
            $ok = wp_schedule_event(time() + 300, $schedule, 'ss_backup_scheduled', [], true);
            if (is_wp_error($ok) || !$ok) {
                throw new Failure('WordPress could not persist the backup schedule.');
            }
        }
    }
    public static function wake(): void
    {
        AsyncWorker::wake();
        if (!wp_next_scheduled('ss_backup_worker')) {
            wp_schedule_single_event(time() + 15, 'ss_backup_worker');
        }
    }
    public static function worker(): void
    {
        try {
            AsyncWorker::run();
        } catch (WorkerBusy $e) {
            // Another browser/cron request owns the lock and will advance the job.
            return;
        } catch (\Throwable $e) {
            update_option('ss_backup_emergency', ['error' => sanitize_text_field($e->getMessage()),'time' => time()], false);
        }
    }
    public static function routes(): void
    {
        register_rest_route('ss-backup/v1', '/state', ['methods' => 'GET','permission_callback' => static fn () => current_user_can('manage_options') && !is_multisite(),'callback' => [self::class,'state']]);
        register_rest_route('ss-backup/v1', '/action', ['methods' => 'POST','permission_callback' => static fn () => current_user_can('manage_options') && !is_multisite(),'callback' => [self::class,'action']]);
    }
    private static function dispatchTick(): ?array
    {
        // Administrator-triggered fallback when signed loopbacks are blocked.
        ignore_user_abort(true);
        AsyncWorker::run();
        $job = Storage::active();
        return $job ? Storage::publicJob($job) : null;
    }
    private static function scheduleNotice(): string
    {
        $notice = (string)get_option('ss_backup_schedule_error', '');
        if ($notice === 'A backup worker is busy. Try again shortly.') {
            delete_option('ss_backup_schedule_error');
            return '';
        }
        return $notice;
    }
    private static function emergency(): ?array
    {
        $notice = get_option('ss_backup_emergency', null);
        if (!is_array($notice)) {
            return null;
        }
        // Older releases persisted temporary lock contention after the request ended.
        // Clear only that legacy notice; never remove the lock file or active job.
        if (($notice['error'] ?? '') === 'A backup worker is busy. Try again shortly.') {
            delete_option('ss_backup_emergency');
            return null;
        }
        return $notice;
    }
    public static function state(): array
    {
        $error = '';
        $jobs = [];
        $active = null;
        $path = '';
        try {
            $path = Storage::root();
            $jobs = Storage::list();
            $j = Storage::active();
            $active = $j ? Storage::publicJob($j) : null;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        $connections = Cloud::publicConfig();
        foreach ($connections as $p => &$c) {
            $c['connect_url'] = add_query_arg('_wpnonce', wp_create_nonce('ss_backup_connect_'.$p), admin_url('admin-post.php?action=ss_backup_oauth_start&provider='.$p));
        } unset($c);
        foreach ($jobs as &$job) {
            $job['downloads'] = [];
            $job['local_parts_present'] = 0;
            if ($job['kind'] === 'backup') {
                foreach (array_keys($job['parts'] ?? []) as $name) {
                    if (!is_file(Storage::directory($job['id']).'/'.$name)) {
                        continue;
                    }
                    $job['local_parts_present']++;
                    if ($job['status'] !== 'complete') { continue; }
                    $job['downloads'][] = ['name' => $name,'url' => add_query_arg('_wpnonce', wp_create_nonce('ss_backup_download_'.$job['id']), add_query_arg(['action' => 'ss_backup_download','id' => $job['id'],'part' => $name], admin_url('admin-post.php')))];
                }
            }
        } unset($job);
        return ['health' => Health::report(),'emergency' => self::emergency(),'version' => SS_BACKUP_VERSION,'settings' => Settings::get(),'components' => Support::components(),'connections' => $connections,'archive_password_set' => get_option('ss_backup_archive_key', '') !== '','jobs' => $jobs,'active' => $active,'storage' => ['path' => $path,'error' => $error,'free_bytes' => $path ? disk_free_space($path) : null],'environment' => ['php' => PHP_VERSION,'wordpress' => get_bloginfo('version'),'zip' => class_exists('ZipArchive'),'openssl' => function_exists('openssl_encrypt'),'next_scheduled' => wp_next_scheduled('ss_backup_scheduled'),'cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON],'schedule_error' => self::scheduleNotice()];
    }
    public static function action(\WP_REST_Request $request)
    {
        try {
            Support::requireAdmin();
            $input = $request->get_json_params();
            $input = is_array($input) ? $input : [];
            $action = $input['action'] ?? '';
            $result = match($action) {
                'backup' => Backup::create(Support::selected($input['components'] ?? [])),
                'tick' => self::dispatchTick(), 'resume' => Backup::resume(Support::id($input['id'] ?? '')),
                'retry_upload' => Transfer::retry(Support::id($input['id'] ?? '')),
                'cancel' => Backup::cancel(Support::id($input['id'] ?? '')),
                'dismiss_notice' => delete_option(($input['id'] ?? '') === 'schedule' ? 'ss_backup_schedule_error' : 'ss_backup_emergency'),
                'health_start' => Health::start(!empty($input['deep'])), 'health_step' => Health::step(Support::id($input['id'] ?? '')),
                'settings' => Settings::save(is_array($input['settings'] ?? null) ? $input['settings'] : []),
                'cloud_config' => self::cloudConfig($input), 'disconnect' => Cloud::disconnect(Cloud::provider($input['provider'] ?? '')),
                'restore' => self::restore($input), 'rollback' => Restore::rollback(Support::id($input['id'] ?? '')),
                'discard' => Restore::discard(Support::id($input['id'] ?? '')), 'delete' => self::delete($input),
                'import_status' => self::importStatus($input), 'verify' => self::verify($input), 'import_start' => self::importStart($input), 'import_finish' => self::importFinish($input),
                default => throw new Failure('Unknown action.'),
            };
            return ['ok' => true,'result' => $result];
        } catch (\Throwable $e) {
            return new \WP_Error('ss_backup_error', sanitize_text_field($e->getMessage()), ['status' => 400]);
        }
    }
    private static function cloudConfig(array $input): array
    {
        Cloud::saveConfig(Cloud::provider($input['provider'] ?? ''), (array)($input['config'] ?? []));
        return Cloud::publicConfig();
    }
    private static function restore(array $input): array
    {
        $id = Support::id($input['id'] ?? '');
        if (($input['confirmation'] ?? '') !== $id) {
            throw new Failure('Type the complete backup ID to confirm replacing the selected site data.');
        }
        return Restore::create($id, Support::selected($input['components'] ?? []));
    }
    private static function delete(array $input): bool
    {
        return Storage::lock(static function () use ($input) {
            $id = Support::id($input['id'] ?? '');
            $job = Storage::job($id);
            if ($job['kind'] === 'restore') {
                throw new Failure('Use Discard recovery journal to remove restore snapshots.');
            }Storage::deleteLocal($id);
            return true;
        });
    }
    private static function verify(array $input): array
    {
        $id = Support::id($input['id'] ?? '');
        $job = Storage::job($id);
        $name = (string)($input['part'] ?? '');
        if (!isset($job['parts'][$name])) {
            throw new Failure('Unknown archive part.');
        }
        $h = Archive::verify(Storage::directory($id).'/'.$name, Archive::password($job));
        return ['part' => $h['part'],'total_parts' => $h['total_parts'],'verified' => true];
    }
    public static function download(): void
    {
        try {
            Support::requireAdmin();
            $id = Support::id(sanitize_text_field(wp_unslash($_GET['id'] ?? '')));
            check_admin_referer('ss_backup_download_'.$id);
            $job = Storage::job($id);
            $name = sanitize_text_field(wp_unslash($_GET['part'] ?? ''));
            if ($job['kind'] !== 'backup' || $job['status'] !== 'complete' || !isset($job['parts'][$name]) || basename($name) !== $name) {
                throw new Failure('Completed backup part not found.');
            }
            $file = Storage::directory($id).'/'.$name;
            if (!is_file($file) || !hash_equals($job['parts'][$name]['sha256'], hash_file('sha256', $file))) {
                throw new Failure('Download blocked: archive missing or checksum changed.');
            }
            if (function_exists('set_time_limit')) { @set_time_limit(0); }
            while (ob_get_level()) {
                ob_end_clean();
            }nocache_headers();
            header('Content-Type: application/zip');
            header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="'.$name.'"');
            header('Content-Length: '.filesize($file));
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            $fp = fopen($file, 'rb');
            if (!$fp) {
                throw new Failure('Cannot open archive.');
            }while (!feof($fp)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Intentional checksum-verified ZIP binary stream under application/zip; HTML escaping would corrupt the archive. Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                echo fread($fp, 1048576);
                if (connection_aborted()) {
                    break;
                }
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            }fclose($fp);
            exit;
        } catch (\Throwable $e) {
            wp_die(esc_html($e->getMessage()), 'SS Vault', ['response' => 400]);
        }
    }
    private static function importStart(array $input): array
    {
        return Storage::lock(static function () use ($input) {
            $count = (int)($input['count'] ?? 0);
            if ($count < 1 || $count > 10000) {
                throw new Failure('Choose 1–10,000 ZIP parts from one backup set.');
            }$id = bin2hex(random_bytes(16));
            wp_mkdir_p(Storage::directory($id));
            $job = ['id' => $id,'kind' => 'backup','status' => 'uploading','phase' => 'import','created_at' => gmdate('c'),'parts' => [],'components' => [],'settings' => array_merge(Settings::get(), ['destinations' => []]),'remote' => [],'expected_parts' => $count,'files' => 0,'bytes' => 0,'progress' => 0,'message' => 'Upload all ZIP parts from one backup set','warnings' => ['imported' => 'Imported archives may contain executable plugin/theme code. Restore only backups you trust.']];
            $password = (string)($input['password'] ?? '');
            if (strlen($password) > 256) {
                throw new Failure('Archive password is too long.');
            }if ($password !== '') {
                $job['archive_secret'] = Support::seal(['password' => $password], 'backup:'.$id);
            }
            Storage::save($job);
            return ['id' => $id];
        });
    }
    public static function importChunk(): void
    {
        try {
            Support::requireAdmin();
            check_admin_referer('ss_backup_import');
            $result = Storage::lock(static function () {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Upload nonce was checked before this lock closure.
                $id = Support::id(sanitize_text_field(wp_unslash($_POST['id'] ?? '')));
                $job = Storage::job($id);
                if ($job['status'] !== 'uploading') {
                    throw new Failure('Import is not accepting uploads.');
                }
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Upload nonce was checked before this lock closure.
                $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
                if (!preg_match('/\Ass-backup-[a-f0-9]{32}-part-[0-9]{4,6}\.zip\z/D', $name)) {
                    throw new Failure('Select SS-Backup ZIP parts only.');
                }
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Upload nonce was checked before this lock closure.
                $total = intval(wp_unslash($_POST['total'] ?? 0));
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Upload nonce was checked before this lock closure.
                $offset = intval(wp_unslash($_POST['offset'] ?? -1));
                // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload nonce was checked before this lock closure. PHP upload metadata is checked with UPLOAD_ERR_OK, is_uploaded_file, byte limits and the archive-name allowlist below.
                $file = $_FILES['chunk'] ?? [];
                if ($total < 1 || $total > 17179869184 || $offset < 0 || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 2097152 || !is_uploaded_file($file['tmp_name'] ?? '')) {
                    throw new Failure('Invalid upload chunk or PHP upload limit reached.');
                }
                if (!isset($job['parts'][$name]) && count($job['parts']) >= $job['expected_parts']) {
                    throw new Failure('Too many archive parts.');
                }
                $path = Storage::directory($id).'/'.$name.'.upload';
                clearstatcache(true, $path);
                $size = is_file($path) ? filesize($path) : 0;
                $bytes = file_get_contents($file['tmp_name']);
                if (!is_string($bytes) || $bytes === '' || $offset + strlen($bytes) > $total) {
                    throw new Failure('Chunk exceeds declared archive length.');
                }
                $complete = Storage::directory($id).'/'.$name;
                if (is_file($complete)) {
                    if (filesize($complete) !== $total) {
                        throw new Failure('Uploaded archive length conflicts with this request.');
                    }
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                    $fp = fopen($complete, 'rb');
                    if (!$fp || fseek($fp, $offset) !== 0) {
                        throw new Failure('Cannot inspect completed upload.');
                    }
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                    $old = fread($fp, strlen($bytes));
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                    fclose($fp);
                    if (!is_string($old) || !hash_equals(hash('sha256', $old), hash('sha256', $bytes))) {
                        throw new Failure('Retried upload differs from the completed archive.');
                    }
                    // Recover even if a worker died after rename but before saving the catalogue.
                    if (!isset($job['parts'][$name])) {
                        $job['parts'][$name] = ['size' => $total, 'sha256' => hash_file('sha256', $complete)];
                        Storage::save($job);
                    }
                    return ['received' => $total];
                }
                if ($size !== $offset) {
                    if ($size >= $offset + strlen($bytes)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        $fp = fopen($path, 'rb');
                        fseek($fp, $offset);
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        $old = fread($fp, strlen($bytes));
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                        fclose($fp);
                        if (hash_equals(hash('sha256', $old), hash('sha256', $bytes))) {
                            return ['received' => $size];
                        }
                    }throw new Failure('Upload offset mismatch. Restart this import.');
                }
                if (file_put_contents($path, $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) {
                    throw new Failure('Upload write failed.');
                }$received = $offset + strlen($bytes);
                if ($received === $total) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                    if (!rename($path, Storage::directory($id).'/'.$name)) {
                        throw new Failure('Cannot commit uploaded archive.');
                    }$job['parts'][$name] = ['size' => $total,'sha256' => hash_file('sha256', Storage::directory($id).'/'.$name)];
                    Storage::save($job);
                }
                return ['received' => $received];
            });
            wp_send_json_success($result);
        } catch (\Throwable $e) {
            wp_send_json_error(['message' => sanitize_text_field($e->getMessage())], 400);
        }
    }
    private static function importStatus(array $input): array
    {
        return Storage::lock(static function () use ($input) {
            $job = Storage::job(Support::id($input['id'] ?? ''));
            $name = (string)($input['name'] ?? '');
            if ($job['status'] !== 'uploading' || !preg_match('/\Ass-backup-[a-f0-9]{32}-part-[0-9]{4,6}\.zip\z/D', $name)) {
                throw new Failure('Choose an unfinished import and its original ZIP files.');
            }
            $path = Storage::directory($job['id']).'/'.$name;
            return ['received' => is_file($path) ? filesize($path) : (is_file($path.'.upload') ? filesize($path.'.upload') : 0)];
        });
    }
    private static function importFinish(array $input): array
    {
        return Storage::lock(static function () use ($input) {
            if (Storage::active()) {
                throw new Failure('Finish the active job first.');
            }$job = Storage::job(Support::id($input['id'] ?? ''));
            if ($job['status'] !== 'uploading' || count($job['parts']) !== $job['expected_parts']) {
                throw new Failure('All ZIP parts must be uploaded before verification.');
            }ksort($job['parts'], SORT_NATURAL);
            $job['phase'] = 'import_verify';
            $job['status'] = 'running';
            $job['verify_index'] = 0;
            Storage::save($job);
            Storage::activateJob($job);
            self::wake();
            return Storage::publicJob($job);
        });
    }
    public static function importStep(array &$job): void
    {
        $names = array_keys($job['parts']);
        $i = $job['verify_index'];
        if ($i >= count($names)) {
            $job['phase'] = 'complete';
            return;
        }
        $h = Archive::verify(Storage::directory($job['id']).'/'.$names[$i], Archive::password($job));
        $identity = array_diff_key($h, ['entries' => true,'part' => true]);
        if ($i === 0) {
            $job['source_identity'] = $identity;
            $job['components'] = $h['components'];
        } elseif ($identity !== $job['source_identity']) {
            throw new Failure('Uploaded archives are not from one backup set.');
        }
        if ($h['part'] !== $i + 1 || $h['total_parts'] !== count($names)) {
            throw new Failure('Uploaded backup set has missing or misordered parts.');
        }
        $job['files'] += count($h['entries']);
        $job['bytes'] += array_sum(array_column($h['entries'], 'size'));
        $job['verify_index']++;
        $job['progress'] = (int)(90 * ($i + 1) / count($names));
        Storage::log($job, 'Imported part verified: '.($i + 1));
    }
    public static function assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_ss-backup') {
            return;
        }
        wp_enqueue_style('ss-backup', plugins_url('assets/admin.css', SS_BACKUP_FILE), [], SS_BACKUP_VERSION);
        wp_enqueue_script('ss-backup', plugins_url('assets/admin.js', SS_BACKUP_FILE), [], SS_BACKUP_VERSION, true);
        wp_localize_script('ss-backup', 'SSBackupAdmin', ['locale' => get_user_locale(),'api' => rest_url('ss-backup/v1/'),'nonce' => wp_create_nonce('wp_rest'),'importUrl' => admin_url('admin-post.php?action=ss_backup_import_chunk'),'importNonce' => wp_create_nonce('ss_backup_import'),'chunkSize' => max(16384, min(1048576, (int)(wp_max_upload_size() / 2)))]);
    }
    public static function page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $bn = str_starts_with(get_user_locale(), 'bn');
        echo '<div class="wrap ss-backup-app"><div class="ssb-heading"><div><span class="ssb-eyebrow">'.esc_html($bn ? 'নিরাপদ ব্যাকআপ ও পুনরুদ্ধার' : 'YOUR RECOVERY WORKSPACE').'</span><h1>SS Vault <small>'.esc_html(SS_BACKUP_VERSION).'</small></h1><p>'.esc_html($bn ? 'সহজ ব্যাকআপ। নিজের নিয়ন্ত্রণে।' : 'Easy backup. Confident recovery.').'</p></div><span class="ssb-brand">SS</span></div><div id="ss-backup-notice" role="status" aria-live="polite"></div><div id="ss-backup-root" aria-busy="true">'.esc_html($bn ? 'ব্যাকআপ পাতা খুলছে…' : 'Opening your backup workspace…').'</div><noscript>JavaScript is required for this dashboard. WP-CLI is available for unattended jobs.</noscript></div>';
        $notice = get_transient('ss_backup_notice_'.get_current_user_id());
        if ($notice) {
            delete_transient('ss_backup_notice_'.get_current_user_id());
            echo '<div class="notice notice-info"><p>'.esc_html($notice).'</p></div>';
        }
    }
    private static function cli(): void
    {
        \WP_CLI::add_command('ss-backup', static function ($args, $assoc) {
            try {
                $command = $args[0] ?? 'status';
                if ($command === 'create') {
                    $parts = isset($assoc['components']) ? explode(',', $assoc['components']) : Settings::get()['components'];
                    Backup::create(Support::selected($parts));
                } elseif ($command === 'resume') {
                    Backup::resume(Support::id($assoc['id'] ?? ''));
                } elseif ($command === 'rollback') {
                    Restore::rollback(Support::id($assoc['id'] ?? ''));
                } elseif ($command === 'restore') {
                    if (empty($assoc['yes'])) {
                        throw new Failure('Restore requires --yes and a verified backup ID.');
                    }$source = Storage::job(Support::id($assoc['id'] ?? ''));
                    Restore::create($source['id'], isset($assoc['components']) ? Support::selected(explode(',', $assoc['components'])) : $source['components']);
                } elseif (!in_array($command, ['run','status'], true)) {
                    throw new Failure('Commands: create, run, status, resume, restore, rollback.');
                }
                if ($command !== 'status' && !isset($assoc['no-run'])) {
                    $limit = time() + (int)($assoc['max-seconds'] ?? 3600);
                    while (($job = Storage::active()) && $job['status'] === 'running' && time() < $limit) {
                        if (!empty($job['next_attempt']) && $job['next_attempt'] > time()) {
                            usleep(250000);
                            continue;
                        }
                        $state = Backup::tick();
                        \WP_CLI::log($state['message'] ?? 'Working');
                    }
                }
                $active = Storage::active();
                if ($active && $active['status'] === 'failed') {
                    throw new Failure($active['error']);
                }
                if ($active && $active['status'] === 'running' && $command !== 'status' && !isset($assoc['no-run'])) {
                    \WP_CLI::warning('Time budget ended; operation remains running. Continue with wp ss-backup run.');
                    \WP_CLI::halt(2);
                }
                \WP_CLI::success(Support::json($active ? Storage::publicJob($active) : ['status' => 'idle']));
            } catch (\Throwable $e) {
                \WP_CLI::error($e->getMessage());
            }
        });
    }
}
