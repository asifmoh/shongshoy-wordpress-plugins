<?php

namespace SSBackup;

defined('ABSPATH') || exit;

/** Administrator diagnostics; never deletes site data or changes hosting settings. */
final class Health
{
    private const OPTION = 'ss_backup_health';

    private static function active(): ?array
    {
        try {
            return Storage::active();
        } catch (\Throwable $e) {
            return null;
        }
    }
    private static function locked(callable $operation)
    {
        try {
            Storage::root();
        } catch (\Throwable $e) {
            return $operation();
        }
        return Storage::lock($operation);
    }
    public static function report(): ?array
    {
        $r = get_option(self::OPTION, null);
        return is_array($r) ? array_diff_key($r, ['tables' => true]) : null;
    }

    private static function item(array &$report, string $status, string $title, string $detail, string $action): void
    {
        $bn = match ($title) {
            'PHP and extensions' => 'Hosting-এ 64-bit PHP 8.1+, ZipArchive ও OpenSSL চালু করতে বলুন।',
            'PHP memory headroom' => '৮ MiB-এর কম memory অবশিষ্ট থাকলে অন্য কাজ বন্ধ করুন অথবা hosting থেকে PHP memory বাড়ান। এটি শুধু বর্তমান request-এর পরিমাপ।',
            'Private storage', 'Private storage and atomic writes' => 'Settings-এ public folder-এর বাইরে writable private path দিন। Hosting দিয়ে permissions ও আসল web root যাচাই করুন; backup public করবেন না।',
            'Available backup space' => 'এটি host filesystem-এর ফাঁকা জায়গা; আপনার account quota মাপা হয়নি। Hosting panel-এর quota ও বর্তমান ব্যবহার আলাদাভাবে মিলিয়ে ZIP, staging ও rollback-এর জায়গা নিশ্চিত করুন।',
            'Database transfer limit' => 'Streamed restore-এর জন্য max_allowed_packet অন্তত 192 KiB এবং সবচেয়ে বড় value-এর চেয়ে বেশি লাগবে। প্রয়োজন হলে hosting-কে database setting বাড়াতে বলুন।',
            'Background scheduling' => 'Hosting-এ server cron বা CLI runner সত্যি চলছে কি না পরীক্ষা করুন। এই check ভবিষ্যতে cron চলার নিশ্চয়তা নয়।',
            'Online database engine' => 'সমর্থিত InnoDB table-এ পোস্ট এডিট চালাতে পারেন। Schema/plugin update করবেন না। Hosting-এ দীর্ঘসময় worker চলতে হবে; থেমে গেলে database snapshot নতুন করে শুরু হবে।',
            'Worker dispatch' => 'Hosting firewall-এ signed admin-post.php?action=ss_backup_run request চালু রাখুন অথবা server/CLI runner দিন। এই probe দীর্ঘসময় worker চলার নিশ্চয়তা নয়।',
            'Unresolved operation' => 'কারণ ঠিক করে Resume দিন। পুরোনো database export নতুন streaming পদ্ধতিতে শুরু হবে। অসম্পূর্ণ restore মুছে ফেলার আগে Roll back করুন।',
            'Estimated database working space' => 'এটি আনুমানিক working-space হিসাব। Hosting account quota এবং বর্তমান ব্যবহার আলাদাভাবে যাচাই করুন; host volume-এর free space আপনার account-এর free space নয়।',
            'Failed snapshot directory' => 'এটি PHP দিয়ে থেমে যাওয়া কাজের database folder-এ সরাসরি file তৈরি ও লেখা পরীক্ষা করে। দেখানো নির্দিষ্ট error দেখুন; directory হারালে নতুন snapshot প্রয়োজন।',
            'Private ZIP filesystem' => 'Private storage-এ PHP/libzip দিয়ে ZIP তৈরি ও পুনরায় পড়া পরীক্ষা হয়েছে। ব্যর্থ হলে নির্দিষ্ট ZIP/system error দিন; FTP-তে file দেখা গেলেই এই পরীক্ষা পাস হয় না।',
            'Detailed database scan not run' => 'বিস্তারিত database scan চালিয়ে schema, trigger ও বড় row পরীক্ষা করুন। Quick check database compatibility নিশ্চিত করে না।',
            'Database enumeration' => 'Database permissions ও unsupported view সমস্যা hosting দিয়ে যাচাই করুন।',
            'Archive encryption' => 'আগের ZIP-এর password ও encryption key আলাদা রাখুন। হারানো key ফেরান বা Settings-এ নতুন password দিন; নতুন password পুরোনো ZIP খুলবে না। প্রয়োজন হলে hosting-এ ZIP AES support চালু করতে বলুন।',
            'Google connection', 'Microsoft connection' => 'Cloud storage-এ exact callback register করে authorize করুন। তারপর ছোট upload ও cloud restore পরীক্ষা করুন; saved token মানেই live access নিশ্চিত নয়।',
            default => $status === 'fail' ? 'দেখানো database permission/schema বা max_allowed_packet সমস্যা hosting দিয়ে ঠিক করুন। Check পাস করাতে site table মুছবেন না।' : ($status === 'warning' ? 'এই table সম্পূর্ণ যাচাই হয়নি। Hosting দিয়ে database-native inspection করে আবার পরীক্ষা করুন।' : 'Schema পরীক্ষা হয়েছে। Online snapshot-এ পোস্ট এডিট চালাতে পারেন; schema update করবেন না। Staging-এ restore পরীক্ষা করুন।'),
        };
        $report['checks'][] = compact('status', 'title', 'detail', 'action') + ['action_bn' => $bn];
    }

    public static function start(bool $deep = false): array
    {
        return self::locked(static function () use ($deep) {
            $active = self::active();
            if ($active && $active['status'] === 'running') {
                throw new Failure('Wait for the active operation to finish before starting a health check.');
            }
            $r = ['id' => bin2hex(random_bytes(16)), 'started_at' => gmdate('c'), 'updated_at' => gmdate('c'), 'status' => 'complete','deep' => $deep, 'index' => 0, 'total' => 0,'checks' => []];
            $ok = PHP_INT_SIZE >= 8 && version_compare(PHP_VERSION, '8.1', '>=') && class_exists('ZipArchive') && function_exists('openssl_encrypt');
            self::item($r, $ok ? 'pass' : 'fail', 'PHP and extensions', 'PHP '.PHP_VERSION.'; ZipArchive '.(class_exists('ZipArchive') ? 'available' : 'missing').'; OpenSSL '.(function_exists('openssl_encrypt') ? 'available' : 'missing'), 'Use 64-bit PHP 8.1+ with ZipArchive and OpenSSL. Ask your host to enable missing extensions.');
            $available = Support::memoryAvailable();
            self::item($r, $available >= 8388608 ? 'pass' : ($available >= 2097152 ? 'warning' : 'fail'), 'PHP memory headroom', size_format($available).' currently available. Large values use 64 KiB chunks.', 'Close competing work or ask your host to raise PHP memory if less than 8 MiB remains. Health results reflect this request only.');
            try {
                $path = Storage::root();
                Storage::validateRoot($path);
                $probe = $path.'/.health-'.bin2hex(random_bytes(8));
                try {
                    Support::write($probe, 'SS Vault private storage check');
                    $ok = file_get_contents($probe) === 'SS Vault private storage check';
                } finally {
                    if (is_file($probe)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Direct local streams preserve private checkpoint offsets; atomic writes/probe cleanup require direct filesystem access.
                        unlink($probe);
                    }
                }
                self::item($r, $ok ? 'pass' : 'fail', 'Private storage and atomic writes', $path, 'Keep storage outside every public document root and writable by PHP. Verify the real web-server mapping with your host.');
                $free = disk_free_space($path);
                self::item($r, $free !== false && $free < 16777216 ? 'fail' : 'warning', 'Available backup space', $free === false ? 'Space could not be measured; account quota is unknown.' : size_format($free).' free on the host filesystem; your account quota is NOT measured.', 'Confirm your hosting account quota and current usage separately. A large host filesystem free value is not your usable account space. Estimates are approximate; ZIP/staging/rollback need additional space.');
            } catch (\Throwable $e) {
                self::item($r, 'fail', 'Private storage', $e->getMessage(), 'Set a private writable absolute path in Settings or SS_BACKUP_STORAGE_DIR. Ask your host to correct permissions; do not make backups publicly readable.');
            }
            try {
                $shared = (Settings::get()['backup_mode'] ?? 'shared') === 'shared';
                $engine = $shared ? 'shared-gzip' : OnlineDatabase::engine();
                if ($shared && !extension_loaded('zlib')) { throw new Failure('PHP zlib is required for compressed export.'); }
                $estimate = $shared ? 67108864 : Capacity::database($engine);
                try {
                    Capacity::check($estimate, 'Database capture');
                    self::item($r, 'info', 'Estimated database working space', size_format($estimate).($shared ? ' minimum initial working reserve; total compressed size is unknown until capture. Check account quota separately.' : ' estimated additional space; file packaging is checked after inventory.'), 'This estimate uses approximate table metadata. Hosting quota/inodes and database-server capacity need separate confirmation.');
                } catch (\Throwable $error) {
                    self::item($r, 'fail', 'Estimated database working space', $error->getMessage(), 'Free cancelled job data or configure larger private storage before backup.');
                }
                self::item($r, 'info', 'Online database engine', $shared ? 'Resumable gzip export in short read-only transactions; completed batches survive worker interruption. Rolling consistency, not an atomic snapshot.' : ($engine === 'native' ? 'Native single-transaction streaming adapter available.' : 'Persistent PHP transaction adapter selected.'), 'Normal post edits can continue on supported InnoDB tables. Avoid schema/plugin updates. A terminated snapshot restarts from the beginning; test this host with a real backup and restore.');
                $loopback = AsyncWorker::probe();
                self::item($r, $loopback ? 'pass' : 'warning', 'Worker dispatch', $loopback ? 'Signed same-site worker endpoint responded.' : 'Signed loopback did not respond. Background execution is not verified.', 'Allow signed POST requests to admin-post.php?action=ss_backup_run through hosting authentication/firewall rules, or configure a reliable WP-CLI/server runner. A probe cannot prove the host permits a long snapshot.');
            } catch (\Throwable $e) {
                self::item($r, 'fail', 'Online database engine', $e->getMessage(), 'Ask your host for a compatible native dump client or use the persistent PHP adapter. Cloudflare does not remove origin execution limits.');
            }
            try {
                self::item($r, 'pass', 'Private ZIP filesystem', Archive::probe(), 'This checks current libzip access in private storage. A passing small probe does not certify a large archive or hosting quota.');
            } catch (\Throwable $error) {
                self::item($r, 'fail', 'Private ZIP filesystem', $error->getMessage(), 'Correct the specific libzip/system error. FTP file visibility alone does not prove PHP/libzip access.');
            }
            global $wpdb;
            $packet = (int)$wpdb->get_var('SELECT @@max_allowed_packet');
            self::item($r, $wpdb->last_error || $packet < 196608 ? 'fail' : 'pass', 'Database transfer limit', 'max_allowed_packet: '.size_format($packet), 'Streamed restore requires at least 192 KiB and the server limit must also accommodate the largest individual value. Ask your database host to raise it when needed.');
            self::item($r, defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'warning' : 'info', 'Background scheduling', defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'WordPress automatic cron is disabled.' : 'WordPress cron depends on site traffic.', 'Confirm a working server cron or CLI runner. A health check cannot prove that future scheduled work will execute.');
            try {
                $password = Settings::password();
                $aes = $password === '' || (method_exists('ZipArchive', 'isEncryptionMethodSupported') && \ZipArchive::isEncryptionMethodSupported(\ZipArchive::EM_AES_256, true));
                self::item($r, $aes ? ($password === '' ? 'info' : 'pass') : 'fail', 'Archive encryption', $password === '' ? 'No archive password configured; optional.' : ($aes ? 'Stored password is accessible and ZIP AES encryption is supported.' : 'ZIP AES encryption is unavailable.'), 'Keep the original password and encryption key separately. Restore a missing key or set a new password in Settings; a new password cannot decrypt older archives. Ask your host for ZIP AES support when needed.');
            } catch (\Throwable $e) {
                self::item($r, 'fail', 'Archive encryption', $e->getMessage(), 'Restore the original encryption key or reset the stored password in Settings. Preserve the original password for every existing encrypted ZIP.');
            }
            foreach (Cloud::publicConfig() as $provider => $config) {
                $enabled = in_array($provider, Settings::get()['destinations'], true);
                self::item($r, isset($config['error']) || ($enabled && !$config['connected']) ? 'warning' : 'info', ucfirst($provider).' connection', isset($config['error']) ? $config['error'] : ($config['connected'] ? 'Saved authorization exists; live access not tested.' : 'Not connected'.($enabled ? ' but selected as a destination.' : '; optional.')), 'Configure and authorize in Cloud storage, register the exact displayed callback, then test a small upload and cloud restore. Saved credentials do not prove current provider access.');
            }
            if ($active && $active['status'] === 'failed') {
                self::item($r, 'warning', 'Unresolved operation', $active['error'] ?? 'An operation is stopped.', 'Correct the cause, then Resume. This version can restart old database exports using large-value streaming. Roll back a partially applied restore before discarding its journal.');
                if ($active['kind'] === 'backup' && (in_array($active['phase'], ['database','database_verify'], true) || (in_array('database', $active['components'], true) && in_array($active['phase'], ['scan','archive','seal'], true)))) {
                    try {
                        self::item($r, 'pass', 'Failed snapshot directory', SnapshotWriter::probe($active['id']), 'If files still grow while the dashboard says failed, stop/reconcile the other worker before restarting. Do not delete live snapshot files.');
                    } catch (\Throwable $error) {
                        self::item($r, 'fail', 'Failed snapshot directory', $error->getMessage(), 'Check this private directory from PHP as well as FTP. A missing directory needs a fresh snapshot; permission/quota/filesystem errors need their specific cause corrected.');
                    }
                }
            }
            try {
                $tables = Database::tables();
                if (count($tables) > 2000) {
                    throw new Failure('More than 2,000 site tables; automatic database restore scope exceeded.');
                }
                if ($deep) {
                    $r['tables'] = $tables;
                    $r['total'] = count($tables);
                    $r['status'] = 'running';
                } else {
                    self::item($r, 'info', 'Detailed database scan not run', count($tables).' site tables found.', 'Run the optional database scan to inspect schemas, triggers and largest rows. Quick checks do not certify database compatibility.');
                }
            } catch (\Throwable $e) {
                self::item($r, 'fail', 'Database enumeration', $e->getMessage(), 'Check database SELECT/metadata permissions and unsupported views before backup.');
            }
            self::save($r);
            return self::report();
        });
    }

    public static function step(string $id): array
    {
        return self::locked(static function () use ($id) {
            $r = get_option(self::OPTION, []);
            if (($r['id'] ?? '') !== Support::id($id)) {
                throw new Failure('Health report changed. Start a new check.');
            }
            if ($r['status'] !== 'running') {
                return self::report();
            }
            $active = self::active();
            if ($active && $active['status'] === 'running') {
                throw new Failure('Health scan paused while a backup or restore is running.');
            }
            $table = $r['tables'][$r['index']];
            try {
                $schema = Database::inspect($table);
                $sum = implode(' + ', array_map(static fn ($c) => 'COALESCE(OCTET_LENGTH('.Support::identifier($c).'),0)', $schema['columns']));
                $max = implode(',', array_map(static fn ($c) => 'COALESCE(OCTET_LENGTH('.Support::identifier($c).'),0)', $schema['columns']));
                $max = count($schema['columns']) > 1 ? 'GREATEST('.$max.')' : $max;
                global $wpdb;
                // Only numeric aggregates return to PHP; individual payloads are never fetched.
                $where = $table === $wpdb->options ? $wpdb->prepare(' WHERE option_name NOT LIKE %s AND option_name <> %s', $wpdb->esc_like('ss_backup_').'%', 'cron') : '';
                $select = 'SELECT MAX('.$sum.') AS row_bytes,MAX('.$max.') AS value_bytes FROM '.Support::identifier($table).$where;
                $sql = str_contains($wpdb->db_server_info(), 'MariaDB') ? 'SET STATEMENT max_statement_time=2 FOR '.$select : str_replace('SELECT ', 'SELECT /*+ MAX_EXECUTION_TIME(2000) */ ', $select);
                $old = $wpdb->suppress_errors(true);
                try {
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers come from inspected schema or owned recovery tables; cursors/limits are bounded integers and payloads are hex/prepared. See STATIC-ANALYSIS.md.
                    $sizes = $wpdb->get_row($sql, ARRAY_A);
                } finally {
                    $wpdb->suppress_errors($old);
                }
                if ($wpdb->last_error || !is_array($sizes)) {
                    self::item($r, 'warning', $table, 'Detailed size scan did not complete within its query limit or was refused.', 'This table is unverified, not healthy. Run a database-native size inspection or ask your host to investigate; then rerun.');
                } else {
                    $packet = (int)$wpdb->get_var('SELECT @@max_allowed_packet');
                    $value = (int)$sizes['value_bytes'];
                    $row = (int)$sizes['row_bytes'];
                    self::item($r, $value > $packet ? 'fail' : ($row > 2097152 ? 'info' : 'pass'), $table, 'Largest row '.size_format($row).'; largest value '.size_format($value).($row > 2097152 ? '; exported in chunks.' : ''), $value > $packet ? 'Ask your database host to set max_allowed_packet above the largest value before restore. Export can still stream it.' : 'Supported schema checked. Normal post edits can continue during an online snapshot; avoid schema updates and perform a real staging restore.');
                }
            } catch (\Throwable $e) {
                self::item($r, 'fail', $table, $e->getMessage(), 'Resolve missing TRIGGER/metadata permissions or unsupported schema (views, triggers, foreign keys, engines) with your database administrator. Do not delete site tables to silence the check.');
            }
            $r['index']++;
            if ($r['index'] >= $r['total']) {
                $r['status'] = 'complete';
                unset($r['tables']);
            }
            self::save($r);
            return self::report();
        });
    }

    private static function save(array $r): void
    {
        $r['updated_at'] = gmdate('c');
        $r['summary'] = ['fail' => 0,'warning' => 0,'pass' => 0,'info' => 0];
        foreach ($r['checks'] as $check) {
            $r['summary'][$check['status']]++;
        }
        update_option(self::OPTION, $r, false);
        if (get_option(self::OPTION) !== $r) {
            throw new Failure('Could not persist health report. Check database write permissions.');
        }
    }
}
