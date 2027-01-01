<?php
namespace SSBackup;
defined('ABSPATH') || exit;

/** Estimates plus live write guards; not a hosting-quota certificate. */
final class Capacity
{
    public static function database(string $engine): int
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($wpdb->prefix).'%'), ARRAY_A);
        if ($wpdb->last_error || !is_array($rows)) {
            throw new Failure('Cannot estimate database staging space. Check database metadata permissions.');
        }
        $bytes = 0;
        foreach ($rows as $row) {
            $bytes += (int)($row['Data_length'] ?? 0) * ($engine === 'native' ? 8 : 4) + (int)($row['Rows'] ?? 0) * 512;
        }
        return max(67108864, $bytes);
    }
    public static function check(int $bytes, string $stage): void
    {
        try { Support::requireSpace(Storage::root(), $bytes); }
        catch (Failure $error) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain domain exception, encoded by REST and escaped at dashboard/HTML sinks; stage is an internal label and size_format receives an integer.
            throw new Failure($stage.' needs approximately '.size_format($bytes).' additional private disk space. Free cancelled job files or choose larger private storage. Hosting quota/inodes must also permit writes.');
        }
    }
}
