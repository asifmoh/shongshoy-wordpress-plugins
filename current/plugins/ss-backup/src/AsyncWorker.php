<?php

namespace SSBackup;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- The local dispatch flock and bounded, durable timestamp stream must use direct local filesystem handles. See docs/STATIC-ANALYSIS.md.

final class Cancelled extends Failure
{
}

/** Signed, same-site dispatch. The browser only observes; flock fences publishers. */
final class AsyncWorker
{
    private static bool $queued = false;
    private static bool $running = false;

    public static function boot(): void
    {
        add_action('admin_post_ss_backup_run', [self::class, 'endpoint']);
        add_action('admin_post_nopriv_ss_backup_run', [self::class, 'endpoint']);
    }

    public static function wake(): void
    {
        if (self::$queued || self::$running || PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        self::$queued = true;
        // Dispatch AFTER create/tick releases its lock, not during that critical section.
        register_shutdown_function(static function () {
            try {
                $job = Storage::active();
                if ($job && $job['status'] === 'running') {
                    self::dispatch($job['id']);
                }
            } catch (\Throwable $ignored) {
                // Cron remains the independent watchdog; diagnostics show missing progress.
            }
        });
    }

    private static function signed(string $id, string $mode): array
    {
        $expires = time() + 300;
        $nonce = bin2hex(random_bytes(16));
        return ['id' => $id, 'mode' => $mode, 'expires' => $expires, 'nonce' => $nonce, 'signature' => hash_hmac('sha256', $id.'|'.$mode.'|'.$expires.'|'.$nonce, wp_salt('auth'))];
    }

    public static function authorized(array $input): bool
    {
        if (!is_string($input['id'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/D', $input['id']) || !in_array($input['mode'] ?? '', ['run', 'probe'], true) || !is_string($input['nonce'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/D', $input['nonce']) || !is_numeric($input['expires'] ?? null) || (int)$input['expires'] < time() || (int)$input['expires'] > time() + 300 || !is_string($input['signature'] ?? null)) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $input['id'].'|'.$input['mode'].'|'.$input['expires'].'|'.$input['nonce'], wp_salt('auth')), $input['signature']);
    }

    public static function dispatch(string $id): void
    {
        $active = Storage::active();
        if (!$active || $active['id'] !== $id || $active['status'] !== 'running' || ($active['next_attempt'] ?? 0) > time()) {
            return;
        }
        $lock = fopen(Storage::root().'/dispatch.lock', 'c+b');
        if (!$lock) {
            return;
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return;
            }
            $last = (int)stream_get_contents($lock);
            if (time() - $last < 5) {
                return;
            }
            rewind($lock);
            if (!ftruncate($lock, 0) || fwrite($lock, (string)time()) === false || !fflush($lock)) {
                return;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        wp_remote_post(admin_url('admin-post.php?action=ss_backup_run'), ['timeout' => 1, 'blocking' => false, 'redirection' => 0, 'sslverify' => true, 'body' => self::signed(Support::id($id), 'run')]);
    }

    public static function probe(): bool
    {
        $id = bin2hex(random_bytes(16));
        $response = wp_remote_post(admin_url('admin-post.php?action=ss_backup_run'), ['timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'body' => self::signed($id, 'probe')]);
        return !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 && hash_equals('ss-vault:'.$id, wp_remote_retrieve_body($response));
    }

    public static function endpoint(): void
    {
        $input = wp_unslash($_POST);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::authorized($input)) {
            status_header(403);
            exit;
        }
        nocache_headers();
        if ($input['mode'] === 'probe') {
            status_header(200);
            echo 'ss-vault:'.esc_html($input['id']);
            exit;
        }
        $active = Storage::active();
        if (!$active || $active['id'] !== $input['id'] || $active['status'] !== 'running') {
            status_header(204);
            exit;
        }
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        status_header(202);
        header('Content-Length: 0');
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        self::run();
        exit;
    }

    public static function run(): void
    {
        self::$running = true;
        $deadline = microtime(true) + 20;
        try {
            do {
                $state = Backup::tick();
                if (!$state || $state['status'] !== 'running' || !empty($state['next_attempt'])) {
                    return;
                }
            } while (microtime(true) < $deadline);
        } catch (WorkerBusy $ignored) {
            return;
        } finally {
            self::$running = false;
            self::$queued = false;
            self::wake();
        }
    }

    public static function checkCancel(string $id): void
    {
        if (Storage::cancelRequested($id)) {
            throw new Cancelled('Backup cancelled. No incomplete snapshot was published.');
        }
    }
}
