<?php

namespace SSBackup;

defined('ABSPATH') || exit;
final class CloudFailure extends Failure
{
    public function __construct(string $message, public bool $retryable = false, public int $delay = 0)
    {
        parent::__construct($message);
    }
}
final class Cloud
{
    private const KEY = 'ss_backup_cloud';
    public static function provider(string $provider): string
    {
        if (!in_array($provider, ['google','microsoft'], true)) {
            throw new Failure('Unsupported storage provider.');
        } return $provider;
    }
    public static function config(string $provider): array
    {
        self::provider($provider);
        $all = get_option(self::KEY, []);
        return empty($all[$provider]) ? [] : Support::open($all[$provider], 'cloud:'.$provider);
    }
    private static function store(string $provider, array $config): void
    {
        $all = get_option(self::KEY, []);
        if (!is_array($all)) {
            $all = [];
        }
        $all[$provider] = Support::seal($config, 'cloud:'.$provider);
        update_option(self::KEY, $all, false);
        if (get_option(self::KEY) !== $all) {
            throw new Failure('Cloud credentials could not be persisted.');
        }
    }
    public static function publicConfig(): array
    {
        $out = [];
        foreach (['google','microsoft'] as $provider) {
            try {
                $c = self::config($provider);
                $out[$provider] = ['client_id' => $c['client_id'] ?? '','secret_stored' => !empty($c['client_secret']),'connected' => !empty($c['refresh_token']),'callback' => self::callback($provider),'parent' => $c['parent'] ?? 'root','tenant' => $c['tenant'] ?? 'common'];
            } catch (\Throwable $e) {
                $out[$provider] = ['connected' => false,'error' => $e->getMessage(),'callback' => self::callback($provider)];
            }
        }
        return $out;
    }
    public static function saveConfig(string $provider, array $input): void
    {
        Storage::lock(static function () use ($provider, $input) {
            self::saveConfigLocked($provider, $input);
        });
    }
    private static function saveConfigLocked(string $provider, array $input): void
    {
        Support::requireAdmin();
        $c = self::config($provider);
        $id = sanitize_text_field($input['client_id'] ?? '');
        $secret = trim((string)($input['client_secret'] ?? ''));
        if (($c['client_id'] ?? '') !== $id || ($secret !== '' && ($c['client_secret'] ?? '') !== $secret)) {
            unset($c['access_token'],$c['refresh_token'],$c['expires'],$c['folder']);
        }
        $c['client_id'] = $id;
        if ($secret !== '') {
            $c['client_secret'] = $secret;
        }
        $tenant = (string)($input['tenant'] ?? 'common');
        if (!preg_match('/\A(?:common|consumers|organizations|[a-f0-9-]{36})\z/Di', $tenant)) {
            throw new Failure('Invalid Microsoft tenant.');
        }
        if (($c['tenant'] ?? 'common') !== $tenant) {
            unset($c['access_token'],$c['refresh_token'],$c['expires'],$c['folder']);
        }
        $c['tenant'] = $tenant;
        $parent = (string)($input['parent'] ?? 'root');
        if (!preg_match('/\A[A-Za-z0-9_-]{1,256}\z/D', $parent)) {
            throw new Failure('Invalid Google parent-folder ID.');
        }
        if (($c['parent'] ?? 'root') !== $parent) {
            unset($c['folder']);
        } $c['parent'] = $parent;
        self::store($provider, $c);
    }
    public static function disconnect(string $provider): void
    {
        Support::requireAdmin();
        Storage::lock(static function () use ($provider) {
            $active = Storage::active();
            if ($active && $active['phase'] === 'cloud') {
                throw new Failure('Cancel or finish the cloud upload before disconnecting.');
            }
            $c = self::config($provider);
            unset($c['access_token'],$c['refresh_token'],$c['expires'],$c['folder']);
            self::store($provider, $c);
        });
    }
    public static function callback(string $provider): string
    {
        return add_query_arg(['action' => 'ss_backup_oauth_callback','provider' => $provider], admin_url('admin-post.php'));
    }
    private static function fingerprint(array $config): string
    {
        return hash('sha256', Support::json(array_intersect_key($config, array_flip(['client_id','client_secret','tenant','parent']))));
    }
    public static function authorizationUrl(string $endpoint, array $parameters): string
    {
        return $endpoint.'?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }
    public static function connect(): void
    {
        try {
            Support::requireAdmin();
            $p = self::provider(sanitize_key(wp_unslash($_GET['provider'] ?? '')));
            check_admin_referer('ss_backup_connect_'.$p);
            $c = self::config($p);
            if (empty($c['client_id']) || empty($c['client_secret'])) {
                throw new Failure('Save your OAuth client ID and client secret first.');
            }
            if (wp_parse_url(self::callback($p), PHP_URL_SCHEME) !== 'https') {
                throw new Failure('Use HTTPS for cloud OAuth callbacks.');
            }
            $state = bin2hex(random_bytes(32));
            $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
            $stored = update_option('ss_backup_oauth_'.$p.'_'.get_current_user_id(), ['state' => hash('sha256', $state),'session' => hash('sha256', wp_get_session_token()),'expires' => time() + 600,'verifier' => $verifier,'fingerprint' => self::fingerprint($c)], false);
            if (!$stored) {
                throw new Failure('Cannot persist OAuth verification state. Check database writes.');
            }
            $scopes = $p === 'google' ? 'https://www.googleapis.com/auth/drive.file' : 'offline_access Files.ReadWrite';
            $url = $p === 'google' ? 'https://accounts.google.com/o/oauth2/v2/auth' : 'https://login.microsoftonline.com/'.rawurlencode($c['tenant'] ?? 'common').'/oauth2/v2.0/authorize';
            $args = ['client_id' => $c['client_id'],'redirect_uri' => self::callback($p),'response_type' => 'code','scope' => $scopes,'state' => $state,'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),'code_challenge_method' => 'S256'];
            if ($p === 'google') {
                $args += ['access_type' => 'offline','prompt' => 'consent'];
            }
            $host = wp_parse_url($url, PHP_URL_HOST);
            add_filter('allowed_redirect_hosts', static function ($hosts) use ($host) {
                $hosts[] = $host;
                return $hosts;
            });
            wp_safe_redirect(self::authorizationUrl($url, $args));
            exit;
        } catch (\Throwable $e) {
            self::finish($e->getMessage());
        }
    }
    public static function oauthCallback(): void
    {
        try {
            Support::requireAdmin();
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth uses one-use, expiring PKCE state bound to this user/session/configuration instead of a WordPress action nonce.
            $p = self::provider(sanitize_key(wp_unslash($_GET['provider'] ?? '')));
            $record = Storage::lock(static function () use ($p) {
                $key = 'ss_backup_oauth_'.$p.'_'.get_current_user_id();
                $r = get_option($key, []);
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth uses one-use, expiring PKCE state bound to this user/session/configuration instead of a WordPress action nonce.
                $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
                if (!is_array($r) || ($r['expires'] ?? 0) < time() || !hash_equals($r['state'] ?? '', hash('sha256', $state)) || !hash_equals($r['session'] ?? '', hash('sha256', wp_get_session_token())) || !hash_equals($r['fingerprint'] ?? '', self::fingerprint(self::config($p)))) {
                    throw new Failure('OAuth state expired or belongs to another login/configuration. Reconnect.');
                }
                delete_option($key);
                return $r;
            });
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth uses one-use, expiring PKCE state bound to this user/session/configuration instead of a WordPress action nonce.
            if (!empty($_GET['error']) || empty($_GET['code'])) {
                throw new Failure('Cloud authorization was declined or returned no code.');
            }
            $c = self::config($p);
            $url = self::tokenUrl($p, $c);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth uses one-use, expiring PKCE state bound to this user/session/configuration instead of a WordPress action nonce.
            $r = self::http('POST', $url, [], ['client_id' => $c['client_id'],'client_secret' => $c['client_secret'],'grant_type' => 'authorization_code','code' => sanitize_text_field(wp_unslash($_GET['code'])),'redirect_uri' => self::callback($p),'code_verifier' => $record['verifier']]);
            $token = self::body($r);
            if (empty($token['access_token']) || empty($token['refresh_token'])) {
                throw new Failure('The provider did not issue offline access. Revoke this app grant and reconnect with consent.');
            }
            $c = array_merge($c, ['access_token' => $token['access_token'],'refresh_token' => $token['refresh_token'],'expires' => time() + (int)($token['expires_in'] ?? 3600)]);
            Storage::lock(static function () use ($p, $c, $record) {
                if (!hash_equals($record['fingerprint'], self::fingerprint(self::config($p)))) {
                    throw new Failure('Cloud configuration changed during authorization. Reconnect.');
                }
                self::store($p, $c);
                self::folder($p);
            });
            self::finish('Cloud storage connected.');
        } catch (\Throwable $e) {
            self::finish($e->getMessage());
        }
    }
    private static function finish(string $message): void
    {
        set_transient('ss_backup_notice_'.get_current_user_id(), sanitize_text_field($message), 120);
        wp_safe_redirect(admin_url('admin.php?page=ss-backup'));
        exit;
    }
    private static function tokenUrl(string $p, array $c): string
    {
        return $p === 'google' ? 'https://oauth2.googleapis.com/token' : 'https://login.microsoftonline.com/'.rawurlencode($c['tenant'] ?? 'common').'/oauth2/v2.0/token';
    }
    private static function token(string $p): string
    {
        $c = self::config($p);
        if (empty($c['refresh_token'])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
            throw new Failure('Connect '.$p.' storage before uploading.');
        }
        if (!empty($c['access_token']) && ($c['expires'] ?? 0) > time() + 90) {
            return $c['access_token'];
        }
        $r = self::http('POST', self::tokenUrl($p, $c), [], ['client_id' => $c['client_id'],'client_secret' => $c['client_secret'],'grant_type' => 'refresh_token','refresh_token' => $c['refresh_token']]);
        $data = self::body($r);
        if (empty($data['access_token'])) {
            throw new Failure('Cloud access token unavailable. Reconnect storage.');
        }
        $c['access_token'] = $data['access_token'];
        $c['expires'] = time() + (int)($data['expires_in'] ?? 3600);
        if (!empty($data['refresh_token'])) {
            $c['refresh_token'] = $data['refresh_token'];
        } self::store($p, $c);
        return $c['access_token'];
    }
    public static function validUrl(string $url, bool $session = false): bool
    {
        $host = strtolower((string)wp_parse_url($url, PHP_URL_HOST));
        if (wp_parse_url($url, PHP_URL_SCHEME) !== 'https' || wp_parse_url($url, PHP_URL_USER) || wp_parse_url($url, PHP_URL_PORT) || wp_parse_url($url, PHP_URL_FRAGMENT)) {
            return false;
        }
        if (in_array($host, ['www.googleapis.com','oauth2.googleapis.com','graph.microsoft.com','login.microsoftonline.com'], true)) {
            return true;
        }
        if ($session) {
            foreach (['.up.1drv.com','.1drv.com','.sharepoint.com','.sharepoint-df.com','.onedrive.com','.storage.live.com'] as $suffix) {
                if (str_ends_with($host, $suffix)) {
                    return true;
                }
            }
        }
        return false;
    }
    private static function http(string $method, string $url, array $headers = [], $body = null, bool $session = false, array $allowed = []): array
    {
        if (!self::validUrl($url, $session)) {
            throw new Failure('Unapproved cloud API/upload destination.');
        }
        $args = ['method' => $method,'timeout' => 20,'redirection' => 0,'sslverify' => true,'limit_response_size' => 2097152,'headers' => $headers];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $r = wp_safe_remote_request($url, $args);
        if (is_wp_error($r)) {
            throw new CloudFailure('Cloud connection interrupted. The local backup is retained; the next attempt probes its offset.', true);
        }
        $code = (int)wp_remote_retrieve_response_code($r);
        if (($code < 200 || $code >= 300) && $code !== 308 && !in_array($code, $allowed, true)) {
            $after = wp_remote_retrieve_header($r, 'retry-after');
            $delay = is_numeric($after) ? (int)$after : max(0, (int)strtotime((string)$after) - time());
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
            
            $provider = str_contains((string)wp_parse_url($url, PHP_URL_HOST), 'google') ? 'Google' : 'Microsoft';
            $data = self::body($r);
            $reason = $data['error']['errors'][0]['reason'] ?? $data['error']['code'] ?? '';
            $reason = is_string($reason) && preg_match('/\A[a-zA-Z0-9_]{1,80}\z/D', $reason) ? $reason : '';
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain domain exception: provider is fixed, code is integer and reason is allowlisted; REST encodes and the dashboard/HTML handler escapes at the output boundary.
            throw new CloudFailure($provider.' request rejected (HTTP '.$code.($reason ? '; '.$reason : '').'). Local backup retained.'.(in_array($code, [401], true) ? ' Reconnect the account.' : ''), in_array($code, [408,429,500,502,503,504], true), min(86400, $delay));
        }
        return $r;
    }
    private static function body(array $response): array
    {
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($data) ? $data : [];
    }
    private static function api(string $p, string $method, string $url, ?array $body = null, array $allowed = []): array
    {
        $headers = ['Authorization' => 'Bearer '.self::token($p)];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        return self::http($method, $url, $headers, $body === null ? null : Support::json($body), false, $allowed);
    }
    private static function folder(string $p): string
    {
        $c = self::config($p);
        if (!empty($c['folder'])) {
            return $c['folder'];
        }
        if ($p === 'google') {
            $parent = $c['parent'] ?? 'root';
            $tag = substr(hash('sha256', home_url('/')), 0, 16);
            $query = "trashed = false and mimeType = 'application/vnd.google-apps.folder' and '".$parent."' in parents and appProperties has { key='ss_backup_site' and value='".$tag."' }";
            $r = self::body(self::api($p, 'GET', add_query_arg(['q' => $query,'fields' => 'files(id)','pageSize' => 10], 'https://www.googleapis.com/drive/v3/files')));
            $id = $r['files'][0]['id'] ?? '';
            if (!$id) {
                $r = self::body(self::api($p, 'POST', 'https://www.googleapis.com/drive/v3/files', ['name' => 'SS-Backup','mimeType' => 'application/vnd.google-apps.folder','parents' => [$parent],'appProperties' => ['ss_backup_site' => $tag]]));
                $id = $r['id'] ?? '';
            }
        } else {
            $r = self::api($p, 'GET', 'https://graph.microsoft.com/v1.0/me/drive/root:/SS-Backup', null, [404]);
            $data = self::body($r);
            if (wp_remote_retrieve_response_code($r) === 404) {
                $created = self::api($p, 'POST', 'https://graph.microsoft.com/v1.0/me/drive/root/children', ['name' => 'SS-Backup','folder' => (object)[],'@microsoft.graph.conflictBehavior' => 'fail'], [409]);
                $data = self::body(wp_remote_retrieve_response_code($created) === 409 ? self::api($p, 'GET', 'https://graph.microsoft.com/v1.0/me/drive/root:/SS-Backup') : $created);
            }
            $id = $data['id'] ?? '';
        }
        if (!$id) {
            throw new Failure('Could not locate/create the private cloud backup folder.');
        }
        $c = self::config($p);
        $c['folder'] = $id;
        self::store($p, $c);
        return $id;
    }
    public static function step(array &$job): void
    {
        $destinations = $job['settings']['destinations'];
        foreach ($destinations as $p) {
            foreach ($job['parts'] as $name => $meta) {
                if (!empty($job['remote'][$p][$name]['id'])) {
                    continue;
                }
                self::uploadStep($job, $p, $name, $meta);
                return;
            }
        }
        $job['phase'] = 'complete';
    }
    private static function uploadStep(array &$job, string $p, string $name, array $meta): void
    {
        $file = Storage::directory($job['backup_id'] ?? $job['id']).'/'.$name;
        $stamp = is_file($file) ? [filesize($file), filemtime($file), fileinode($file), filectime($file)] : [];
        if (!$stamp || (($job['upload_verified'][$name] ?? null) !== $stamp && !hash_equals($meta['sha256'], hash_file('sha256', $file)))) {
            throw new Failure('Local archive changed before upload.');
        }
        $job['upload_verified'][$name] = $stamp;
        $key = $p.':'.$name;
        if (!isset($job['uploads'][$key])) {
            $job['uploads'][$key] = [];
        } $u = &$job['uploads'][$key];
        $token = self::token($p);
        $folder = self::folder($p);
        $size = $meta['size'];
        if (empty($u['session'])) {
            if ($p === 'google') {
                if (empty($u['file_id'])) {
                    $ids = self::body(self::api($p, 'GET', 'https://www.googleapis.com/drive/v3/files/generateIds?count=1&space=drive'));
                    $u['file_id'] = $ids['ids'][0] ?? '';
                    if (!$u['file_id']) {
                        throw new Failure('Google could not allocate an idempotent file ID.');
                    } Storage::save($job);
                }
                $url = 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($u['file_id']).'?fields=id,size,md5Checksum';
                $existing = self::api($p, 'GET', $url, null, [404]);
                if (wp_remote_retrieve_response_code($existing) === 200 && (int)(self::body($existing)['size'] ?? -1) === $size) {
                    self::confirmed($job, $p, $name, self::body($existing), $file);
                    return;
                }
                $exists = wp_remote_retrieve_response_code($existing) === 200;
                $url = $exists ? 'https://www.googleapis.com/upload/drive/v3/files/'.rawurlencode($u['file_id']).'?uploadType=resumable&fields=id,size,md5Checksum' : 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id,size,md5Checksum';
                $body = $exists ? ['name' => $name] : ['id' => $u['file_id'],'name' => $name,'parents' => [$folder],'appProperties' => ['ss_backup' => '1','ss_backup_id' => $job['backup_id'] ?? $job['id']]];
                $response = self::http($exists ? 'PATCH' : 'POST', $url, ['Authorization' => 'Bearer '.$token,'Content-Type' => 'application/json','X-Upload-Content-Type' => 'application/zip','X-Upload-Content-Length' => (string)$size], Support::json($body), false, [409]);
                if ((int)wp_remote_retrieve_response_code($response) === 409) {
                    $known = self::api($p, 'GET', 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($u['file_id']).'?fields=id,size,md5Checksum', null, [404]);
                    if ((int)wp_remote_retrieve_response_code($known) === 200) {
                        if ((int)(self::body($known)['size'] ?? -1) === $size) { self::confirmed($job, $p, $name, self::body($known), $file); }
                        return; // A partial existing file gets PATCH on the next tick, with the SAME allocated ID.
                    }
                    throw new CloudFailure('Google upload ID conflict (HTTP 409). Metadata is not visible yet; local backup retained.', true, 5);
                }
                $u['session'] = (string)wp_remote_retrieve_header($response, 'location');
            } else {
                $response = self::api($p, 'POST', 'https://graph.microsoft.com/v1.0/me/drive/items/'.rawurlencode($folder).':/'.rawurlencode($name).':/createUploadSession', ['item' => ['@microsoft.graph.conflictBehavior' => 'replace','name' => $name]]);
                $u['session'] = self::body($response)['uploadUrl'] ?? '';
            }
            if (!self::validUrl($u['session'], true)) {
                throw new Failure('Provider returned an unsafe upload session URL.');
            }
            Storage::log($job, 'Cloud session created: '.$p.' / '.$name);
            return;
        }
        if ($p === 'google') {
            $r = self::http('PUT', $u['session'], ['Authorization' => 'Bearer '.$token,'Content-Length' => '0','Content-Range' => 'bytes */'.$size], '', true, [404,410]);
            $code = (int)wp_remote_retrieve_response_code($r);
            if (in_array($code, [404,410], true)) {
                unset($u['session']);
                return;
            }
            if ($code === 200 || $code === 201) {
                self::confirmed($job, $p, $name, self::body($r), $file);
                return;
            }
            $range = (string)wp_remote_retrieve_header($r, 'range');
            $offset = 0;
            if ($range !== '') {
                if (!preg_match('/\Abytes=0-(\d+)\z/D', $range, $m)) {
                    throw new Failure('Invalid Google acknowledged byte range.');
                } $offset = (int)$m[1] + 1;
            }
        } else {
            $r = self::http('GET', $u['session'], [], null, true, [404,410]);
            $code = (int)wp_remote_retrieve_response_code($r);
            if (in_array($code, [404,410], true)) {
                $known = self::body(self::api($p, 'GET', 'https://graph.microsoft.com/v1.0/me/drive/items/'.rawurlencode($folder).':/'.rawurlencode($name).'?select=id,size,file', null, [404]));
                if (!empty($known['id']) && (int)($known['size'] ?? -1) === $size) {
                    self::confirmed($job, $p, $name, $known, $file);
                    return;
                }
                unset($u['session']);
                return;
            }
            $data = self::body($r);
            $range = $data['nextExpectedRanges'][0] ?? '';
            if (!preg_match('/\A(\d+)-\d*\z/D', $range, $m)) {
                throw new Failure('Microsoft did not return a resumable upload offset.');
            } $offset = (int)$m[1];
        }
        if ($offset < 0 || $offset >= $size) {
            throw new Failure('Invalid cloud upload offset.');
        }
        // 5 MiB is divisible by both providers' required chunk granularities.
        $length = min(5242880, $size - $offset);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        $fp = fopen($file, 'rb');
        if (!$fp || fseek($fp, $offset) !== 0) {
            throw new Failure('Cannot read upload chunk.');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        } $bytes = fread($fp, $length);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
        fclose($fp);
        if (!is_string($bytes) || strlen($bytes) !== $length) {
            throw new Failure('Incomplete local upload chunk.');
        }
        $headers = ['Content-Length' => (string)$length,'Content-Range' => 'bytes '.$offset.'-'.($offset + $length - 1).'/'.$size,'Content-Type' => 'application/zip'];
        if ($p === 'google') {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        $r = self::http('PUT', $u['session'], $headers, $bytes, true);
        $code = (int)wp_remote_retrieve_response_code($r);
        if (in_array($code, [200,201], true)) {
            self::confirmed($job, $p, $name, self::body($r), $file);
        } else {
            Storage::log($job, 'Uploading '.$p.': '.min(100, (int)(100 * ($offset + $length) / $size)).'% of '.$name);
        }
        $job['progress'] = 90;
    }
    public static function downloadStep(array &$restore, array $backup, string $name): void
    {
        $key = 'download_failed_'.$name;
        try {
            self::downloadAttempt($restore, $backup, $name);
        } catch (\Throwable $e) {
            $chosen = $restore['download_provider'][$name] ?? null;
            if (!$chosen || ($e instanceof CloudFailure && $e->retryable && ($restore['cloud_attempts'] ?? 0) < 5)) {
                throw $e;
            }
            $restore[$key][$chosen] = true;
            $tmp = Storage::directory($backup['id']).'/'.$name.'.downloading';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Reset the owned private download checkpoint before provider failover.
            if (is_file($tmp) && !unlink($tmp)) {
                throw new Failure('Cannot reset cloud download before switching providers.');
            }
            foreach ($backup['remote'] ?? [] as $provider => $parts) {
                if (!isset($restore[$key][$provider]) && !empty($parts[$name]['id'])) {
                    $restore['cloud_attempts'] = 0;
                    Storage::log($restore, 'Trying another cloud copy after: '.$e->getMessage());
                    return;
                }
            }
            throw $e;
        }
    }
    private static function downloadAttempt(array &$restore, array $backup, string $name): void
    {
        $provider = null;
        $remote = null;
        foreach ($backup['remote'] ?? [] as $p => $parts) {
            try {
                $available = !empty(self::config($p)['refresh_token']);
            } catch (\Throwable $error) {
                $restore['download_failed_'.$name][$p] = true;
                continue;
            }
            if (empty($restore['download_failed_'.$name][$p]) && !empty($parts[$name]['id']) && $available) {
                $provider = $p;
                $remote = $parts[$name];
                break;
            }
        }
        if (!$provider) {
            throw new Failure('Local ZIP is absent and no connected cloud copy is available. Reconnect storage or import all ZIP parts.');
        }
        $restore['download_provider'][$name] = $provider;
        $path = Storage::directory($backup['id']).'/'.$name;
        $tmp = $path.'.downloading';
        $expected = $backup['parts'][$name];
        clearstatcache(true, $tmp);
        $offset = is_file($tmp) ? filesize($tmp) : 0;
        if ($offset > $expected['size']) {
            throw new Failure('Cloud download checkpoint exceeds expected size.');
        }
        if ($offset === $expected['size']) {
            if (!hash_equals($expected['sha256'], hash_file('sha256', $tmp))) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
                @unlink($tmp);
                throw new Failure('Downloaded cloud archive failed SHA-256 verification. The partial download was discarded.');
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local atomic rename, private permissions and bounded streams require direct filesystem access; WP_Filesystem transports cannot supply these invariants.
            if (!rename($tmp, $path)) {
                throw new Failure('Cannot commit verified cloud download.');
            } return;
        }
        Support::requireSpace(Storage::root(), min(1048576, $expected['size'] - $offset));
        $length = min(1048576, $expected['size'] - $offset);
        $headers = ['Range' => 'bytes='.$offset.'-'.($offset + $length - 1)];
        if ($provider === 'google') {
            $url = 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($remote['id']).'?alt=media';
            $headers['Authorization'] = 'Bearer '.self::token($provider);
        } else {
            $response = self::api($provider, 'GET', 'https://graph.microsoft.com/v1.0/me/drive/items/'.rawurlencode($remote['id']).'/content', null, [302,303,307]);
            $url = (string)wp_remote_retrieve_header($response, 'location');
            if (!self::validUrl($url, true)) {
                throw new Failure('Microsoft returned an unapproved download URL.');
            }
        }
        if (!self::validUrl($url, true)) {
            throw new Failure('Unapproved cloud download destination.');
        }
        $response = wp_safe_remote_request($url, ['method' => 'GET','timeout' => 20,'redirection' => 0,'sslverify' => true,'limit_response_size' => $length + 1,'headers' => $headers]);
        if (is_wp_error($response)) {
            throw new CloudFailure('Cloud download interrupted. The partial file is retained for retry.', true);
        }
        $code = (int)wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($code === 429 || $code >= 500) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Domain exception, not HTML output; REST uses JSON, dashboard escapes text, and HTML error handlers use esc_html at the output boundary.
            throw new CloudFailure('Cloud download temporarily unavailable (HTTP '.$code.').', true);
        }
        if ($code === 206) {
            $range = (string)wp_remote_retrieve_header($response, 'content-range');
            if ($range !== 'bytes '.$offset.'-'.($offset + $length - 1).'/'.$expected['size']) {
                throw new Failure('Cloud download Content-Range mismatch.');
            }
        } elseif (!($code === 200 && $offset === 0 && $length === $expected['size'])) {
            throw new Failure('Cloud server did not honor the download range.');
        }
        if (strlen($body) !== $length || file_put_contents($tmp, $body, FILE_APPEND | LOCK_EX) !== $length) {
            throw new Failure('Cloud download chunk was incomplete.');
        }
        $restore['progress'] = 5;
    }
    private static function confirmed(array &$job, string $p, string $name, array $data, string $file): void
    {
        $expected = $job['parts'][$name];
        if (empty($data['id']) || (int)($data['size'] ?? -1) !== $expected['size']) {
            throw new Failure('Cloud completion did not confirm the expected file ID and size. Local archive retained.');
        }
        $verification = 'size';
        if ($p === 'google') {
            if (empty($data['md5Checksum']) || !hash_equals(strtolower($data['md5Checksum']), md5_file($file))) {
                throw new Failure('Google Drive checksum mismatch.');
            } $verification = 'md5';
        } elseif (!empty($data['file']['hashes']['sha256Hash'])) {
            if (!hash_equals(strtolower($data['file']['hashes']['sha256Hash']), $expected['sha256'])) {
                throw new Failure('OneDrive checksum mismatch.');
            } $verification = 'sha256';
        }
        $job['remote'][$p][$name] = ['id' => (string)$data['id'],'size' => $expected['size'],'verification' => $verification];
        unset($job['uploads'][$p.':'.$name]);
        Storage::log($job, 'Cloud upload confirmed: '.$p.' / '.$name.' ('.$verification.')');
    }
}
