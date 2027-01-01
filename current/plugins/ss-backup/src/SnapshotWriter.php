<?php

namespace SSBackup;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Private local seekable streams, checked writes and restrictive permissions cannot be supplied by remote WP_Filesystem transports. See docs/STATIC-ANALYSIS.md.

/** Converts bounded value streams to the existing, non-executable recovery format. */
final class SnapshotWriter
{
    private array $job;
    private array $schemas;
    private string $directory;
    private string $table = '';
    private $output = null;
    private $spool = null;
    private array $values = [];
    private array $lengths = [];
    private int $column = 0;
    private int $size = 0;
    private int $position = 0;
    private string $buffer = '';
    private int $rows = 0;
    private bool $ignore = false;
    private bool $verifying = false;
    private float $reported = 0;
    private float $checked = 0;

    public function __construct(array $job, array $schemas)
    {
        $this->job = $job;
        $this->schemas = $schemas;
        $this->directory = self::directory($job);
        if (!wp_mkdir_p($this->directory)) {
            throw new Failure('Cannot create snapshot directory.');
        }
    }

    public function schemas(): array
    {
        $this->flush();
        if (is_resource($this->output)) {
            $ok = fclose($this->output); $this->output = null;
            if (!$ok) { throw new Failure('Cannot finish the compressed database segment.'); }
        }
        $this->verifying = true;
        foreach ($this->schemas as $name => &$schema) {
            // Empty tables still have a real, verified segment.
            if ($schema['rows'] === 0 && !is_file($this->path($schema['file']))) {
                if (str_ends_with($schema['file'], '.gz')) {
                    $empty = gzencode('', 1);
                    if ($empty === false) { throw new Failure('Cannot compress empty database segment.'); }
                    Support::write($this->path($schema['file']), $empty);
                } else { Support::write($this->path($schema['file']), ''); }
            }
            $digest = str_repeat('0', 64);
            $rows = 0;
            foreach ($schema['files'] as $segment) {
                $path = $this->path($segment);
                if (!is_file($path) || is_link($path)) {
                    throw new Failure('A captured database segment disappeared before publication. No completed snapshot was produced; restart the capture.');
                }
                $stream = self::readSegment($path);
                if (!$stream) { throw new Failure('Cannot verify captured database segment before publication.'); }
                $crc = hash_init('crc32b'); $rawBytes = 0;
                try {
                    while (($line = Support::databaseLine($stream)) !== false) {
                        $digest = hash('sha256', $digest.$line);
                        hash_update($crc, $line); $rawBytes += strlen($line);
                        $record = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
                        $control = $record['__ss_backup_stream__'] ?? null;
                        if (!is_array($control) || ($control['type'] ?? '') === 'end') { $rows++; }
                        $this->heartbeat();
                    }
                } finally { fclose($stream); }
                if (str_ends_with($segment, '.gz')) {
                    $footer = file_get_contents($path, false, null, -8);
                    if (!is_string($footer) || strlen($footer) !== 8) { throw new Failure('Truncated gzip database segment.'); }
                    $gzip = unpack('Vcrc/Vsize', $footer);
                    if ($gzip['size'] !== $rawBytes || sprintf('%08x', $gzip['crc']) !== hash_final($crc)) { throw new Failure('Gzip database checksum or expanded size differs from capture.'); }
                }
            }
            if ($rows !== $schema['rows'] || !hash_equals($schema['digest'], $digest)) {
                throw new Failure('Captured database segment verification failed before publication. No completed snapshot was produced.');
            }
        }
        $this->verifying = false;
        return $this->schemas;
    }

    public function table(string $name, array $columns): void
    {
        $schema = $this->schemas[$name] ?? [];
        $writable = array_values(array_diff($columns, $schema['generated_columns'] ?? []));
        if (!$schema || $writable !== $schema['columns'] || count(array_unique($columns)) !== count($columns)) {
            throw new Failure('Native dump columns do not match the inspected database schema.');
        }
        if ($name !== $this->table) {
            $this->flush();
            if (is_resource($this->output)) {
                fclose($this->output);
            }
            $this->output = null;
            $this->table = $name;
            $this->position = 0;
        }
    }

    public function begin(): void
    {
        $this->ignore = false;
        $this->values = [];
        $this->lengths = [];
        $this->column = 0;
        $this->size = 0;
        if (is_resource($this->spool)) {
            if (!ftruncate($this->spool, 0) || fseek($this->spool, 0) !== 0) {
                throw new Failure('Cannot reset snapshot value spool.');
            }
            fclose($this->spool);
            $this->spool = null;
        }
    }

    public function value(?string $chunk, bool $new = false): void
    {
        if ($this->ignore) {
            return;
        }
        if ($new) {
            $this->column = count($this->lengths);
            $this->lengths[] = $chunk === null ? null : 0;
            $this->values[] = $chunk === null ? null : '';
        }
        if ($chunk === null) {
            return;
        }
        if ($this->lengths[$this->column] === null) {
            throw new Failure('Invalid NULL database value.');
        }
        if (!$this->spool && $this->size + strlen($chunk) > DatabaseStream::THRESHOLD) {
            Support::requireSpace(Storage::root(), $this->size + strlen($chunk));
            $path = Storage::directory($this->job['id']).'/snapshot-row.tmp';
            $this->spool = fopen($path, 'w+b');
            if (!$this->spool || !chmod($path, 0600)) {
                throw new Failure('Cannot create private large-value spool.');
            }
            foreach ($this->values as $value) {
                if ($value !== null) {
                    $this->write($this->spool, $value);
                }
            }
            $this->values = [];
        }
        if ($this->spool) {
            Support::requireSpace(Storage::root(), strlen($chunk));
            $this->write($this->spool, $chunk);
        } else {
            $this->values[$this->column] .= $chunk;
        }
        $this->size += strlen($chunk);
        $this->lengths[$this->column] += strlen($chunk);
        if ($this->lengths[$this->column] > 4294967295) {
            throw new Failure('A database value exceeds the supported recovery length.');
        }
    }

    public function column(string $name): bool
    {
        $this->ignore = in_array($name, $this->schemas[$this->table]['generated_columns'] ?? [], true);
        return $this->ignore;
    }

    public function end(): void
    {
        $schema = &$this->schemas[$this->table];
        if (count($this->lengths) !== count($schema['columns'])) {
            throw new Failure('Incomplete native database row.');
        }
        // Runtime options/cron must never overwrite the active recovery instance.
        if ($this->table === $GLOBALS['wpdb']->options) {
            $index = array_search('option_name', $schema['columns'], true);
            if ($index === false) {
                throw new Failure('Options schema has no option_name column.');
            }
            $name = $this->cell($index);
            if (in_array($name, Support::runtimeOptionNames(), true) || str_starts_with($name, 'ss_backup_')) {
                return;
            }
        }
        if (!$this->spool) {
            $record = [];
            foreach ($schema['columns'] as $i => $name) {
                $record[$name] = $this->values[$i] === null ? null : base64_encode($this->values[$i]);
            }
            $this->record($record);
        } else {
            $this->record(['__ss_backup_stream__' => ['type' => 'start', 'lengths' => $this->lengths]]);
            rewind($this->spool);
            foreach ($this->lengths as $i => $length) {
                for ($offset = 0; $offset < (int)$length; $offset += strlen($chunk)) {
                    $chunk = fread($this->spool, min(DatabaseStream::CHUNK, $length - $offset));
                    if ($chunk === false || $chunk === '') {
                        throw new Failure('Large-value spool is truncated.');
                    }
                    $this->record(['__ss_backup_stream__' => ['type' => 'chunk', 'column' => $i, 'offset' => $offset, 'data' => base64_encode($chunk)]]);
                }
            }
            $this->record(['__ss_backup_stream__' => ['type' => 'end']]);
        }
        $schema['rows']++;
        $this->rows++;
        $this->heartbeat();
    }

    private function cell(int $index): string
    {
        if (!$this->spool) {
            return (string)$this->values[$index];
        }
        $length = (int)$this->lengths[$index];
        if ($length > 4096) {
            throw new Failure('Invalid options key length.');
        }
        $offset = array_sum(array_slice($this->lengths, 0, $index));
        if (fseek($this->spool, $offset) !== 0) {
            throw new Failure('Cannot inspect private options key.');
        }
        return $length ? (string)fread($this->spool, $length) : '';
    }

    public function frame(array $frame): void
    {
        if (!in_array($frame['type'] ?? '', ['start','chunk','end'], true)) { throw new Failure('Invalid internal capture frame.'); }
        $this->record(['__ss_backup_stream__' => $frame]);
        if ($frame['type'] === 'end') { $this->schemas[$this->table]['rows']++; $this->rows++; }
    }

    private function record(array $record): void
    {
        $schema = &$this->schemas[$this->table];
        $line = Support::json($record)."\n";
        if ($this->position && $this->position + strlen($line) > 4194304) {
            $this->flush();
            if ($this->output) {
                fclose($this->output);
                $this->output = null;
            }
            $schema['files'][] = hash('sha256', $this->table).'-'.sprintf('%06d', ($schema['segment_start'] ?? 0) + count($schema['files']) + 1).'.ndjson'.(!empty($this->job['compressed_capture']) ? '.gz' : '');
            $this->position = 0;
        }
        $schema['digest'] = hash('sha256', $schema['digest'].$line);
        $this->buffer .= $line;
        $this->position += strlen($line);
        if (strlen($this->buffer) >= 131072) {
            $this->flush();
        }
    }

    private function path(string $file): string
    {
        return $this->directory.'/'.$file;
    }

    private function flush(): void
    {
        if ($this->buffer === '') {
            return;
        }
        Support::requireSpace(Storage::root(), strlen($this->buffer));
        if (!$this->output) {
            $schema = $this->schemas[$this->table];
            $this->output = self::openSegment($this->path(end($schema['files'])));
            if (!empty($this->job['compressed_capture']) && !stream_filter_append($this->output, 'zlib.deflate', STREAM_FILTER_WRITE, ['window' => 31, 'level' => 1])) {
                throw new Failure('Cannot start gzip database compression.');
            }
        }
        $this->write($this->output, $this->buffer);
        if (!fflush($this->output)) {
            throw new Failure('Cannot flush snapshot segment.');
        }
        $this->buffer = '';
    }

    /** Never truncate an existing segment or silently recreate a lost snapshot directory. */
    private static function openSegment(string $path)
    {
        $warning = '';
        $directory = dirname($path);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            clearstatcache(true, $directory);
            set_error_handler(static function ($severity, $message) use (&$warning) {
                if ($severity === E_WARNING) { $warning = $message; return true; }
                return false;
            });
            try { $fp = fopen($path, 'x+b'); }
            finally { restore_error_handler(); }
            if ($fp) {
                if (!chmod($path, 0600)) { fclose($fp); unlink($path); throw new Failure('Cannot protect private snapshot segment.'); }
                return $fp;
            }
            if (!is_dir($directory) || !preg_match('/No such file|Stale file handle|Interrupted system call/i', $warning)) { break; }
            usleep(50000);
        }
        clearstatcache();
        $reason = match (true) {
            (bool)preg_match('/No such file/i', $warning) => 'PATH_NOT_FOUND',
            (bool)preg_match('/Permission denied/i', $warning) => 'ACCESS_DENIED',
            (bool)preg_match('/quota/i', $warning) => 'QUOTA_EXCEEDED',
            (bool)preg_match('/No space/i', $warning) => 'NO_SPACE',
            (bool)preg_match('/File exists/i', $warning) => 'SEGMENT_EXISTS',
            (bool)preg_match('/Too many open files/i', $warning) => 'OPEN_FILES_LIMIT',
            (bool)preg_match('/open_basedir/i', $warning) => 'OPEN_BASEDIR',
            (bool)preg_match('/Stale file handle/i', $warning) => 'STALE_HANDLE',
            (bool)preg_match('/Input\/output/i', $warning) => 'IO_ERROR',
            (bool)preg_match('/Read-only/i', $warning) => 'READ_ONLY',
            default => 'OPEN_FAILED',
        };
        $exists = is_dir($directory);
        $free = $exists ? @disk_free_space($directory) : false;
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain domain exception, JSON encoded/escaped at output; only an internal filename and allowlisted diagnostics leave this method.
        throw new Failure('Cannot create snapshot segment ['.$reason.']; directory='.($exists ? 'present' : 'missing').'; writable='.($exists && is_writable($directory) ? 'yes' : 'no').'; free_bytes='.($free === false ? 'unknown' : (string)(int)$free).'; segment='.basename($path).'. Run Health Check. If the directory disappeared, restart the snapshot; existing segments cannot form a complete backup.');
    }

    public static function readSegment(string $path)
    {
        if (is_link($path) || !is_file($path)) { throw new Failure('A database segment is missing or unsafe.'); }
        return fopen((str_ends_with($path, '.gz') ? 'compress.zlib://' : '').$path, 'rb');
    }

    public static function probe(string $id): string
    {
        $path = self::directory(Storage::job($id)).'/'.hash('sha256', random_bytes(16)).'-999999.ndjson';
        $fp = null;
        $created = false;
        try {
            $fp = self::openSegment($path);
            $created = true;
            if (fwrite($fp, str_repeat('P', 4096)) !== 4096 || !fflush($fp) || (function_exists('fsync') && !fsync($fp))) {
                throw new Failure('Snapshot directory probe opened but its write/synchronization failed.');
            }
            fclose($fp); $fp = null;
            if (!rename($path, $path.'.checked')) { throw new Failure('Snapshot directory probe write passed but rename failed.'); }
            return 'Create, write, sync, rename and delete passed in the failed job database directory. This proves current access only; it does not explain an earlier transient failure.';
        } finally {
            if (is_resource($fp)) { fclose($fp); }
            foreach ($created ? [$path, $path.'.checked'] : [] as $owned) {
                if (is_file($owned) && !unlink($owned)) { throw new Failure('Snapshot probe could not remove its owned test file. Check directory permissions.'); }
            }
        }
    }
    private static function directory(array $job): string
    {
        $name = $job['capture_directory'] ?? 'database';
        if ($name !== 'database' && !preg_match('/\Acapture-[a-f0-9]{32}\z/D', $name)) { throw new Failure('Invalid snapshot generation directory.'); }
        return Storage::directory($job['id']).'/'.$name;
    }

    private function write($stream, string $data): void
    {
        if ($data !== '' && fwrite($stream, $data) !== strlen($data)) {
            throw new Failure('Snapshot write failed; check private disk space.');
        }
    }

    public function heartbeat(): void
    {
        Storage::assertLease();
        $now = microtime(true);
        if ($now - $this->checked < 0.2) {
            return;
        }
        $this->checked = $now;
        AsyncWorker::checkCancel($this->job['id']);
        if ($now - $this->reported < 1) {
            return;
        }
        $this->reported = $now;
        $reportedRows = ($this->job['snapshot_rows_base'] ?? 0) + $this->rows;
        Support::write(Storage::directory($this->job['id']).'/snapshot-progress.json', Support::json(['heartbeat' => time(), 'message' => $this->verifying ? 'Verifying captured database segments before publication — '.$this->rows.' rows' : (!empty($this->job['compressed_capture']) ? 'Compressed export: ' : 'Online snapshot: ').$this->table.' — '.$reportedRows.' rows', 'snapshot_rows' => $reportedRows]));
    }

    public function close(): void
    {
        if (is_resource($this->output)) {
            fclose($this->output);
        }
        if (is_resource($this->spool)) {
            fclose($this->spool);
        }
        $this->output = $this->spool = null;
        $path = Storage::directory($this->job['id']).'/snapshot-row.tmp';
        if (is_file($path)) {
            unlink($path);
        }
    }
}
