<?php

namespace SSBackup;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Native-process descriptors and a private growing spool require direct local streams and permissions; every output is private and checked. See docs/STATIC-ANALYSIS.md.

/** A native dump is parsed as data; no SQL from an archive is ever executed. */
final class NativeDump
{
    private static array $clients = [];

    public static function client(string $binary): ?array
    {
        if (array_key_exists($binary, self::$clients)) {
            return self::$clients[$binary];
        }
        $pipes = [];
        // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Trusted executable/version probe; argv array, fixed --version flag, no shell or request-supplied commands.
        $process = @proc_open([$binary, '--version'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['file','/dev/null','w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return self::$clients[$binary] = null;
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        $text = '';
        $deadline = microtime(true) + 3;
        do {
            $text .= (string)fread($pipes[1], 4096);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $text .= (string)stream_get_contents($pipes[1], 4096);
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline && strlen($text) < 8192);
        if ($status['running']) {
            proc_terminate($process, 9);
        }
        fclose($pipes[1]);
        proc_close($process);
        if (!$status['running'] && preg_match('/(?:mysqldump|mariadb-dump).*?(?:Distrib |Ver |from )([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i', $text, $match)) {
            $maria = stripos($text, 'MariaDB') !== false;
            // MariaDB's "Ver" is its dump protocol version; Distrib is the server/client release.
            if (preg_match('/Distrib ([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i', $text, $release)) {
                $match[1] = $release[1];
            }
            if (version_compare($match[1], $maria ? '10.6' : '8.0', '>=')) {
                return self::$clients[$binary] = ['mariadb' => $maria, 'version' => $match[1]];
            }
        }
        return self::$clients[$binary] = null;
    }

    public static function binary(): ?string
    {
        if (!function_exists('proc_open') || !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            return null;
        }
        $configured = defined('SS_BACKUP_DUMP_BINARY') ? SS_BACKUP_DUMP_BINARY : null;
        $names = str_contains($GLOBALS['wpdb']->db_server_info(), 'MariaDB') ? ['mariadb-dump', 'mysqldump'] : ['mysqldump'];
        $paths = $configured !== null ? [$configured] : [];
        if ($configured === null) {
            foreach (array_unique(array_merge(explode(PATH_SEPARATOR, (string)getenv('PATH')), ['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin'])) as $directory) {
                if ($directory !== '' && str_starts_with($directory, '/')) {
                    foreach ($names as $name) {
                        $paths[] = rtrim($directory, '/').'/'.$name;
                    }
                }
            }
        }
        foreach ($paths as $path) {
            if (is_string($path) && str_starts_with($path, '/') && is_file($path) && is_executable($path)) {
                $real = realpath($path);
                if ($real && self::client($real)) {
                    return $real;
                }
            }
        }
        return null;
    }

    private static function quote(string $value): string
    {
        return '"'.strtr($value, ["\\" => "\\\\", '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']).'"';
    }

    public static function run(array $job, array $schemas, SnapshotWriter $writer, string $binary): void
    {
        global $wpdb;
        $host = $wpdb->parse_db_host(DB_HOST);
        if (!$host) {
            throw new Failure('Cannot parse database host for native snapshot.');
        }
        [$hostname, $port, $socket] = $host;
        $options = "[client]\nuser=".self::quote(DB_USER)."\npassword=".self::quote(DB_PASSWORD)."\nhost=".self::quote($hostname)."\n";
        if ($port) {
            $options .= 'port='.(int)$port."\n";
        }
        if ($socket) {
            $options .= 'socket='.self::quote($socket)."\n";
        }
        if (defined('MYSQL_CLIENT_FLAGS') && (MYSQL_CLIENT_FLAGS & MYSQLI_CLIENT_SSL)) {
            // Do not silently downgrade a WordPress TLS connection to plaintext.
            throw new Failure('Native dump TLS requires an explicit client configuration. Set SS_BACKUP_DATABASE_ENGINE to php for the WordPress TLS connection.');
        }
        $credentials = Storage::directory($job['id']).'/native-client.cnf';
        $errors = Storage::directory($job['id']).'/native-error.tmp';
        $raw = Storage::directory($job['id']).'/native-output-'.bin2hex(random_bytes(8)).'.tmp';
        $process = $reader = $capture = $stderr = null;
        $success = false;
        try {
            Support::write($credentials, $options);
            $command = [$binary, '--defaults-file='.$credentials, '--single-transaction', '--quick', '--skip-lock-tables', '--skip-add-locks', '--skip-disable-keys', '--skip-no-autocommit', '--skip-triggers', '--no-tablespaces', '--no-create-info', '--complete-insert', '--hex-blob', '--compact', '--skip-comments', '--default-character-set=binary', '--max-allowed-packet=1G', '--net-buffer-length=65536'];
            if (!self::client($binary)['mariadb']) {
                $command[] = '--set-gtid-purged=OFF';
                $command[] = '--column-statistics=0';
            }
            $command[] = '--';
            $command[] = DB_NAME;
            array_push($command, ...array_keys($schemas));
            $process = null;
            $pipes = [];
            $stderr = fopen($errors, 'w+b');
            if (!$stderr || !chmod($errors, 0600)) {
                throw new Failure('Cannot protect native process diagnostics.');
            }
            $capture = fopen($raw, 'x+b');
            if (!$capture || !chmod($raw, 0600)) {
                throw new Failure('Cannot protect native snapshot spool.');
            }
            $reader = null;
            $success = false;
            register_shutdown_function(static function () use ($credentials, $errors, $raw) {
                // Do not abort a live server result stream on PHP shutdown. The native
                // read-only process can finish its private file, which is never published.
                foreach ([$credentials, $errors, $raw] as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            });
            // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Optional native adapter: validated server-configured binary, structured allowlisted argv and protected credentials; never archive/request SQL or shell commands.
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $capture, 2 => $stderr], $pipes, null, null, ['bypass_shell' => true]);
            if (!is_resource($process)) {
                throw new NativeFailure('Native client could not start.');
            }
            fclose($pipes[0]);
            fclose($capture);
            $capture = null;
            $reader = fopen($raw, 'rb');
            if (!$reader) {
                throw new Failure('Cannot open native snapshot spool.');
            }
            $exit = null;
            $lastData = microtime(true);
            $input = new DumpInput(static function () use ($reader, $process, $writer, &$exit, &$lastData) {
                while (true) {
                    Support::requireSpace(Storage::root(), 33554432);
                    $writer->heartbeat();
                    fseek($reader, 0, SEEK_CUR); // Clear EOF while the writer appends.
                    $data = fread($reader, 65536);
                    if ($data === false) {
                        throw new Failure('Cannot read native database snapshot output.');
                    }
                    if ($data !== '') {
                        $lastData = microtime(true);
                        return $data;
                    }
                    $status = proc_get_status($process);
                    if (!$status['running']) {
                        if ($status['exitcode'] >= 0) {
                            $exit = $status['exitcode'];
                        }
                        // Exit can race the empty fread above; drain after observing exit.
                        fseek($reader, 0, SEEK_CUR);
                        $tail = fread($reader, 65536);
                        return $tail === false ? '' : $tail;
                    }
                    if (microtime(true) - $lastData > 300) {
                        throw new Failure('Native snapshot produced no data for five minutes. Check database load/locks, then retry.');
                    }
                    usleep(20000);
                }
            });
            self::parse($input, $writer);
            fclose($reader);
            $reader = null;
            $code = proc_close($process);
            $process = null;
            if (($exit !== null && $exit >= 0 ? $exit : $code) !== 0) {
                // Native stderr can include connection information: retain no raw output in UI/logs.
                rewind($stderr);
                $diagnostic = (string)fread($stderr, 8192);
                if (preg_match('/no space|disk full|write error|errno[^0-9]*28/i', $diagnostic)) {
                    throw new Failure('Native output storage failed. Check private disk space, quota and inodes; no fallback was attempted.');
                }
                throw new NativeFailure(self::diagnostic($diagnostic, $exit ?? $code));
            }
            $success = true;
        } finally {
            if (is_resource($process)) {
                $deadline = microtime(true) + (defined('SS_BACKUP_NATIVE_DRAIN_SECONDS') ? max(1, min(300, (int)SS_BACKUP_NATIVE_DRAIN_SECONDS)) : 300);
                // Drain the native operation at a safe boundary instead of severing
                // a live DB result. Its stdout is a private file, never a broken pipe.
                do {
                    $status = proc_get_status($process);
                    if (!$status['running']) {
                        break;
                    }
                    clearstatcache(true, $raw);
                    $free = @disk_free_space(Storage::root());
                    if (microtime(true) > $deadline || ($free !== false && $free < 33554432)) {
                        // Owned read-only child only. Never let a failed export fill the origin disk indefinitely.
                        proc_terminate($process);
                        $stop = microtime(true) + 5;
                        while (proc_get_status($process)['running'] && microtime(true) < $stop) { usleep(50000); }
                        if (proc_get_status($process)['running']) { proc_terminate($process, 9); }
                        break;
                    }
                    usleep(50000);
                } while (true);
                proc_close($process);
            }
            if (is_resource($reader)) {
                fclose($reader);
            }
            if (is_resource($capture)) {
                fclose($capture);
            }
            if (is_resource($stderr)) { fclose($stderr); }
            foreach ([$credentials, $errors, $raw] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (!$success) {
                $writer->close();
            }
        }
    }

    private static function diagnostic(string $raw, int $exit): string
    {
        // Only allowlisted categories/numeric codes leave the private stderr; never connection strings or SQL.
        preg_match('/(?:error|errno|got error:)\s*[:(]?\s*([0-9]{1,5})/i', $raw, $match);
        $category = match (true) {
            (bool)preg_match('/access denied|permission|privilege/i', $raw) => 'authentication or database privileges',
            (bool)preg_match('/ssl|tls|certificate/i', $raw) => 'TLS/client configuration',
            (bool)preg_match('/unknown (?:option|variable)|unsupported/i', $raw) => 'client option compatibility',
            (bool)preg_match('/connect|socket|resolve/i', $raw) => 'host, port or socket connection',
            default => 'native client execution',
        };
        return 'Native snapshot failed: '.$category.'; exit '.$exit.(isset($match[1]) ? ', code '.$match[1] : '').'. No completed snapshot was produced.';
    }

    /** Accept only literal INSERT data generated by our fixed dump switches. */
    public static function parse(DumpInput $input, SnapshotWriter $writer): void
    {
        while (($first = $input->peek()) !== '') {
            if (ctype_space($first)) {
                $input->take(1);
                continue;
            }
            if ($first === '/' || $first === '-') {
                $comment = $input->until("\n", 65536);
                if (!str_starts_with($comment, '/*') && !str_starts_with($comment, '--')) {
                    throw new Failure('Unsupported native dump preamble.');
                }
                continue;
            }
            $head = $input->until(' VALUES ', 65536);
            if (!preg_match('/\AINSERT INTO (`(?:[^`]|``)+`) \((.*)\)\z/sD', $head, $match)) {
                throw new Failure('Native dump contains an unsupported statement.');
            }
            $table = str_replace('``', '`', substr($match[1], 1, -1));
            preg_match_all('/`((?:[^`]|``)+)`/', $match[2], $columns);
            $names = array_map(static fn ($name) => str_replace('``', '`', $name), $columns[1]);
            if (implode(', ', array_map([Support::class, 'identifier'], $names)) !== $match[2]) {
                throw new Failure('Invalid native dump column list.');
            }
            $writer->table($table, $names);
            do {
                while (($space = $input->peek()) !== '' && ctype_space($space)) {
                    $input->take(1);
                }
                $input->expect('(');
                $writer->begin();
                foreach ($names as $i => $name) {
                    if ($i) {
                        $input->expect(',');
                    }
                    $generated = $writer->column($name);
                    if ($generated && $input->peek(7) === 'DEFAULT') {
                        $input->take(7);
                    } else {
                        self::literal($input, $writer);
                    }
                }
                $input->expect(')');
                $writer->end();
                $separator = $input->take(1);
                if ($separator !== ',' && $separator !== ';') {
                    throw new Failure('Invalid native dump row separator.');
                }
            } while ($separator === ',');
        }
    }

    private static function literal(DumpInput $input, SnapshotWriter $writer): void
    {
        $first = $input->peek();
        if ($first === "'") {
            $input->take(1);
            $writer->value('', true);
            while (true) {
                $writer->value($input->span("'\\"));
                if (!in_array($input->peek(), ["'", "\\", ''], true)) {
                    continue;
                }
                $char = $input->take(1);
                if ($char === "'") {
                    if ($input->peek() === "'") {
                        $input->take(1);
                        $writer->value("'");
                        continue;
                    }
                    return;
                }
                if ($char !== "\\") {
                    throw new Failure('Truncated native string.');
                }
                $escape = $input->take(1);
                $decoded = match ($escape) {
                    '0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'Z' => "\x1a", "'" => "'", '"' => '"', "\\" => "\\", default => null,
                };
                if ($decoded === null) {
                    throw new Failure('Unsupported native string escape.');
                }
                $writer->value($decoded);
            }
        }
        if ($first === 'N') {
            $input->expect('NULL');
            $writer->value(null, true);
            return;
        }
        if ($input->peek(2) === '0x') {
            $input->take(2);
            $writer->value('', true);
            $carry = '';
            while (true) {
                $part = $carry.$input->span(',)');
                if ($part !== '' && !ctype_xdigit($part)) {
                    throw new Failure('Invalid native binary literal.');
                }
                $carry = strlen($part) % 2 ? substr($part, -1) : '';
                if ($carry !== '') {
                    $part = substr($part, 0, -1);
                }
                if ($part !== '') {
                    $writer->value(hex2bin($part));
                }
                if (in_array($input->peek(), [',', ')'], true)) {
                    if ($carry !== '') {
                        throw new Failure('Odd-length native binary literal.');
                    }
                    return;
                }
            }
        }
        $number = $input->untilAny(',)', 256);
        if (!preg_match('/\A-?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/D', $number)) {
            throw new Failure('Native value is not a supported data literal.');
        }
        $writer->value($number, true);
    }
}

/** A bounded reader; span() never combines a whole large string/hex value. */
final class DumpInput
{
    private string $buffer = '';
    private int $offset = 0;
    private bool $eof = false;
    private $read;

    public function __construct(callable $read)
    {
        $this->read = $read;
    }

    private function fill(int $length = 1): void
    {
        while (strlen($this->buffer) - $this->offset < $length && !$this->eof) {
            $this->buffer = substr($this->buffer, $this->offset);
            $this->offset = 0;
            $part = ($this->read)();
            if (!is_string($part) || strlen($part) > 65536) {
                throw new Failure('Invalid native stream read.');
            }
            $this->eof = $part === '';
            $this->buffer .= $part;
        }
    }

    public function peek(int $length = 1): string
    {
        $this->fill($length);
        return substr($this->buffer, $this->offset, $length);
    }

    public function take(int $length): string
    {
        $value = $this->peek($length);
        if (strlen($value) !== $length) {
            throw new Failure('Truncated native snapshot.');
        }
        $this->offset += $length;
        return $value;
    }

    public function expect(string $value): void
    {
        if ($this->take(strlen($value)) !== $value) {
            throw new Failure('Unexpected native snapshot token.');
        }
    }

    public function span(string $delimiters): string
    {
        $this->fill();
        if ($this->offset === strlen($this->buffer)) {
            throw new Failure('Truncated native data value.');
        }
        $length = strcspn($this->buffer, $delimiters, $this->offset);
        $part = substr($this->buffer, $this->offset, $length);
        $this->offset += $length;
        return $part;
    }

    public function until(string $delimiter, int $limit): string
    {
        $out = '';
        while (true) {
            $this->fill(strlen($delimiter));
            $at = strpos($this->buffer, $delimiter, $this->offset);
            if ($at !== false) {
                $out .= substr($this->buffer, $this->offset, $at - $this->offset);
                $this->offset = $at + strlen($delimiter);
                if (strlen($out) > $limit) {
                    throw new Failure('Native statement header exceeds its limit.');
                }
                return $out;
            }
            if ($this->eof || strlen($out) > $limit) {
                throw new Failure('Truncated or oversized native statement header.');
            }
            $length = max(1, strlen($this->buffer) - $this->offset - strlen($delimiter) + 1);
            $out .= $this->take($length);
        }
    }

    public function untilAny(string $delimiters, int $limit): string
    {
        $out = '';
        do {
            $out .= $this->span($delimiters);
            if (strlen($out) > $limit) {
                throw new Failure('Native numeric value exceeds its limit.');
            }
        } while (!str_contains($delimiters, $this->peek()) || $this->peek() === '');
        return $out;
    }
}
