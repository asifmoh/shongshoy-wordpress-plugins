<?php

namespace SSBackup;

defined('ABSPATH') || exit;

class Failure extends \RuntimeException
{
}

/** Expected overlap with another request, not a persistent job failure. */
final class WorkerBusy extends Failure
{
}

/** A native client/connection capability failure, eligible for a fresh Auto attempt. */
final class NativeFailure extends Failure
{
}

final class Support
{
    /** Read bounded NDJSON without fgets preallocating the entire maximum row size. */
    public static function databaseLine($stream, int $limit = 16777216)
    {
        $line = '';
        while (($part = fgets($stream, 8193)) !== false) {
            $line .= $part;
            if (strlen($line) > $limit) {
                throw new Failure('Database record exceeds the supported size.');
            }
            if (str_ends_with($part, "\n")) {
                return $line;
            }
        }
        if ($line !== '') {
            throw new Failure('Truncated database record.');
        }
        return false;
    }
    public static function memoryAvailable(): int
    {
        $raw = trim((string)ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return 134217728;
        }
        $n = (int)$raw;
        $unit = strtolower(substr($raw, -1));
        $limit = $n * match($unit) {
            'g' => 1073741824,'m' => 1048576,'k' => 1024,default => 1
        };
        return max(0, $limit - memory_get_usage(true));
    }
    public static function requireSpace(string $directory, int $bytes): void
    {
        while (!is_dir($directory) && dirname($directory) !== $directory) {
            $directory = dirname($directory);
        }
        clearstatcache(true, $directory);
        $free = @disk_free_space($directory);
        if ($free !== false && $free < $bytes + 16777216) {
            throw new Failure('Insufficient disk space for safe staging and rollback.');
        }
    }
    public static function replaceFile(string $source, string $target, string $sha256, int $mode, string $job): void
    {
        self::requireSpace(dirname($target), (int)filesize($source));
        $tmp = $target.'.ss-vault-'.self::id($job).'.tmp';
        if (is_link($tmp)) {
            throw new Failure('Unsafe temporary restore file.');
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
        if (is_file($tmp) && !unlink($tmp)) {
            throw new Failure('Cannot clear interrupted temporary restore file.');
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
        $output = @fopen($tmp, 'x+b');
        $input = null;
        if (!$output) {
            throw new Failure('Cannot create restore replacement.');
        }
        try {
            // Never expose PHP/config source through a web-readable temporary extension.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            if (!chmod($tmp, 0000)) {
                throw new Failure('Cannot protect temporary restore bytes.');
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            $input = @fopen($source, 'rb');
            if (!$input || stream_copy_to_stream($input, $output) === false || !fflush($output) || fseek($output, 0) !== 0) {
                throw new Failure('Cannot copy restore replacement.');
            }
            $hash = hash_init('sha256');
            hash_update_stream($hash, $output);
            if (!hash_equals($sha256, hash_final($hash))) {
                throw new Failure('Restore replacement checksum mismatch.');
            }
            if (function_exists('fsync') && !fsync($output)) {
                throw new Failure('Cannot synchronize restore replacement.');
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            if (!rename($tmp, $target) || !chmod($target, $mode)) {
                throw new Failure('Cannot commit restore replacement. Rollback remains available.');
            }
        } finally {
            if ($input) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                fclose($input);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            }fclose($output);
            if (is_file($tmp)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                @unlink($tmp);
            }
        }
    }
    public static function guardedPhp(string $source, string $marker): string
    {
        try {
            $tokens = token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new Failure('A must-use entrypoint is incompatible with this PHP version.');
        }
        $offset = 0;
        $insert = null;
        $skip = null;
        foreach ($tokens as $token) {
            $id = is_array($token) ? $token[0] : null;
            $text = is_array($token) ? $token[1] : $token;
            $offset += strlen($text);
            if ($id === T_OPEN_TAG && $insert === null) {
                $insert = $offset;
            }
            if ($id === T_DECLARE) {
                $skip = 'declare';
            }
            if ($id === T_NAMESPACE) {
                $skip = 'namespace';
            }
            if ($skip && ($text === ';' || $text === '{')) {
                $insert = $offset;
                if ($skip === 'namespace') {
                    break;
                }$skip = null;
                continue;
            }
            if ($insert !== null && !$skip && $id !== T_OPEN_TAG && !in_array($id, [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true)) {
                break;
            }
        }
        if ($insert === null) {
            throw new Failure('Must-use entrypoints must contain valid PHP.');
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates the quoted recovery-marker literal for an inert MU entrypoint, not debug output.
        return substr($source, 0, $insert)."\nif (\\is_file(".var_export($marker, true).")) { return; }\n".substr($source, $insert);
    }
    public static function requireAdmin(): void
    {
        if (!current_user_can('manage_options') || is_multisite()) {
            throw new Failure('Site administrator access is required. Multisite is not supported.');
        }
    }
    public static function json($value): string
    {
        $json = wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!is_string($json)) {
            throw new Failure('JSON encoding failed.');
        }
        return $json;
    }
    public static function write(string $path, string $data): void
    {
        $tmp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
        $fp = @fopen($tmp, 'x+b');
        if (!$fp) {
            throw new Failure('Could not create atomic job/guard data. Check permissions and disk space.');
        }
        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            if (!@chmod($tmp, 0000) || fwrite($fp, $data) !== strlen($data) || !fflush($fp)) {
                throw new Failure('Could not write protected job/guard data.');
            }
            if (function_exists('fsync') && !fsync($fp)) {
                throw new Failure('Could not synchronize job/guard data.');
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            if (!@rename($tmp, $path) || !@chmod($path, 0600)) {
                throw new Failure('Could not commit job/guard data.');
            }
        } finally {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
            fclose($fp);
            if (is_file($tmp)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic replacement, protected permissions and durable byte-offset streams require direct filesystem access; see docs/STATIC-ANALYSIS.md.
                @unlink($tmp);
            }
        }
    }
    public static function read(string $path): array
    {
        $raw = file_get_contents($path);
        if (!is_string($raw)) {
            throw new Failure('Private job data could not be read.');
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new Failure('Invalid job document.');
        }
        return $data;
    }
    public static function id(string $id): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
            throw new Failure('Invalid backup identifier.');
        }
        return $id;
    }
    public static function relative(string $name): string
    {
        if ($name === '' || str_contains($name, '//') || strlen($name) > 4096 || preg_match('/[\x00-\x1f\\\\:]/', $name) || str_starts_with($name, '/') || in_array('..', explode('/', $name), true) || in_array('.', explode('/', $name), true)) {
            throw new Failure('Unsafe archive path.');
        }
        return $name;
    }
    public static function inside(string $path, string $root): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $root), '/');
        return $path === $root || str_starts_with($path, $root . '/');
    }
    public static function query(string $sql)
    {
        global $wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from quoted identifiers, validated DDL/integer cursors and prepared or hexadecimal values; see docs/STATIC-ANALYSIS.md.
        $result = $wpdb->query($sql);
        if ($result === false || $wpdb->last_error) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
            throw new Failure('Database operation failed: ' . substr($wpdb->last_error, 0, 240));
        }
        return $result;
    }
    public static function identifier(string $name): string
    {
        return chr(96) . str_replace(chr(96), chr(96) . chr(96), $name) . chr(96);
    }
    public static function seal(array $data, string $context): string
    {
        if (!function_exists('openssl_encrypt')) {
            throw new Failure('OpenSSL is required for encrypted cloud credentials.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $key = hash('sha256', defined('SS_BACKUP_ENCRYPTION_KEY') ? SS_BACKUP_ENCRYPTION_KEY : wp_salt('auth'), true);
        $cipher = openssl_encrypt(self::json($data), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($cipher === false) {
            throw new Failure('Credential encryption failed.');
        }
        return base64_encode($iv . $tag . $cipher);
    }
    public static function open(string $box, string $context): array
    {
        $raw = base64_decode($box, true);
        if (!is_string($raw) || strlen($raw) < 29) {
            throw new Failure('Credentials unavailable. Reconnect cloud storage.');
        }
        $key = hash('sha256', defined('SS_BACKUP_ENCRYPTION_KEY') ? SS_BACKUP_ENCRYPTION_KEY : wp_salt('auth'), true);
        $json = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);
        if ($json === false) {
            throw new Failure('Cannot decrypt credentials. Restore your encryption key or reconnect.');
        }
        return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
    public static function components(): array
    {
        return ['database' => 'Database', 'uploads' => 'Uploads', 'plugins' => 'Plugins', 'themes' => 'Themes', 'mu-plugins' => 'Must-use plugins', 'other' => 'Other wp-content files'];
    }
    public static function runtimeOptionNames(): array
    {
        // Database-backed salts must not change the key protecting current cloud credentials.
        return ['cron','auth_key','auth_salt','secure_auth_key','secure_auth_salt','logged_in_key','logged_in_salt','nonce_key','nonce_salt','secret_key'];
    }
    public static function runtimePredicate(): string
    {
        global $wpdb;
        $names = self::runtimeOptionNames();
        return $wpdb->prepare('(`option_name` LIKE %s OR `option_name` IN ('.implode(',', array_fill(0, count($names), '%s')).'))', $wpdb->esc_like('ss_backup_').'%', ...$names);
    }
    public static function selected($value): array
    {
        $list = is_array($value) ? array_values(array_intersect(array_keys(self::components()), array_filter($value, 'is_string'))) : [];
        if (!$list) {
            throw new Failure('Select at least one backup component.');
        }
        return $list;
    }
}
