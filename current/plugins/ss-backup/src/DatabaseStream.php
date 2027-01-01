<?php

namespace SSBackup;

defined('ABSPATH') || exit;

/** Large values stay bounded in PHP during both export and recovery. */
final class DatabaseStream
{
    public const CHUNK = 65536;
    public const THRESHOLD = 131072;

    private static function advance(array &$state): void
    {
        while ($state['column'] < count($state['lengths']) && ($state['lengths'][$state['column']] === null || $state['offset'] === $state['lengths'][$state['column']])) {
            $state['column']++;
            $state['offset'] = 0;
        }
    }

    /** Called within the same SQL transaction as the record cursor checkpoint. */
    public static function restore(string $table, array $columns, array $records, ?array &$state, string $cells, ?string $timezone, bool $allowFrames = true): int
    {
        return Database::restoreSession($timezone, static function () use ($table, $columns, $records, &$state, $cells, $allowFrames) {
            global $wpdb;
            $done = 0;
            $normal = [];
            $budget = Database::insertBudget();
            $prefixBytes = strlen($table) * 2 + array_sum(array_map('strlen', $columns)) * 2 + count($columns) * 8 + 256;
            foreach ($records as $record) {
                $stream = count($record) === 1 && is_array($record['__ss_backup_stream__'] ?? null) ? $record['__ss_backup_stream__'] : null;
                if ($stream === null) {
                    if ($state !== null) {
                        throw new Failure('Incomplete large row before normal database data.');
                    }
                    $estimate = $prefixBytes;
                    foreach ($record as $value) {
                        if ($value !== null && !is_string($value)) {
                            throw new Failure('Invalid database row encoding.');
                        }
                        $estimate += $value === null ? 5 : (int)(strlen((string)$value) * 1.5) + 5;
                    }
                    if ($estimate > $budget) {
                        if ($normal) {
                            Database::insertRows($table, $columns, $normal);
                            $normal = [];
                        }
                        $frames = self::frames($columns, $record);
                        $done += self::restore($table, $columns, $frames, $state, $cells, null, true);
                        continue;
                    }
                    $normal[] = $record;
                    $done++;
                    continue;
                }
                if (!$allowFrames) {
                    throw new Failure('Legacy database rows cannot contain undeclared stream frames.');
                }
                if ($normal) {
                    Database::insertRows($table, $columns, $normal);
                    $normal = [];
                }
                if (($stream['type'] ?? '') === 'start') {
                    $lengths = $stream['lengths'] ?? null;
                    if ($state !== null || !is_array($lengths) || !array_is_list($lengths) || count($lengths) !== count($columns)) {
                        throw new Failure('Invalid large database row header.');
                    }
                    $packet = (int)$wpdb->get_var('SELECT @@max_allowed_packet');
                    if ($wpdb->last_error || $packet < self::CHUNK * 3) {
                        throw new Failure('Database max_allowed_packet must be at least 192 KiB for streamed recovery.');
                    }
                    Support::query('DELETE FROM '.Support::identifier($cells));
                    foreach ($lengths as $i => $length) {
                        if ($length !== null && (!is_int($length) || $length < 0 || $length > 4294967295)) {
                            throw new Failure('Invalid database value length.');
                        }
                        if ($length !== null && $length > $packet) {
                            throw new Failure('A restored value exceeds the database server max_allowed_packet setting. Ask the host to increase that database setting before retrying; PHP memory is not the limit.');
                        }
                        Support::query('INSERT INTO '.Support::identifier($cells).' (column_id,chunk_index,payload) VALUES ('.$i.',0'.','.($length === null ? 'NULL' : "X''").')');
                    }
                    $state = ['lengths' => $lengths, 'column' => 0, 'offset' => 0];
                    self::advance($state);
                } elseif (($stream['type'] ?? '') === 'chunk') {
                    if ($state === null || !is_int($stream['column'] ?? null) || !is_int($stream['offset'] ?? null) || $stream['column'] !== $state['column'] || $stream['offset'] !== $state['offset'] || !is_string($stream['data'] ?? null) || strlen($stream['data']) > 87384) {
                        throw new Failure('Invalid or out-of-order large database chunk.');
                    }
                    $data = base64_decode($stream['data'], true);
                    if ($data === false || strlen($data) < 1 || strlen($data) > self::CHUNK || strlen($data) > $state['lengths'][$state['column']] - $state['offset']) {
                        throw new Failure('Invalid database chunk encoding/length.');
                    }
                    $index = $state['column'];
                    $part = intdiv($state['offset'], self::CHUNK) + 1;
                    Support::query('INSERT INTO '.Support::identifier($cells)." (column_id,chunk_index,payload) VALUES (".$index.','.$part.",X'".bin2hex($data)."')");
                    $expected = $state['offset'] + strlen($data);
                    $state['offset'] = $expected;
                    self::advance($state);
                } elseif (($stream['type'] ?? '') === 'end') {
                    if ($state === null || $state['column'] !== count($columns)) {
                        throw new Failure('Incomplete streamed database row.');
                    }
                    self::finish($table, $columns, $state, $cells);
                    Support::query('DELETE FROM '.Support::identifier($cells));
                    $state = null;
                    $done++;
                } else {
                    throw new Failure('Unknown database stream record.');
                }
            }
            if ($normal) {
                Database::insertRows($table, $columns, $normal);
            }
            return $done;
        });
    }
    private static function frames(array $columns, array $row): array
    {
        if (array_keys($row) !== $columns) {
            throw new Failure('Database row columns do not match its schema.');
        }
        $lengths = [];
        $chunks = [];
        foreach ($columns as $i => $name) {
            $value = $row[$name];
            if ($value === null) {
                $lengths[] = null;
                continue;
            }
            if (!is_string($value) || ($bytes = base64_decode($value, true)) === false) {
                throw new Failure('Invalid database value encoding.');
            }
            $lengths[] = strlen($bytes);
            for ($offset = 0; $offset < strlen($bytes); $offset += self::CHUNK) {
                $chunks[] = ['__ss_backup_stream__' => ['type' => 'chunk', 'column' => $i, 'offset' => $offset, 'data' => base64_encode(substr($bytes, $offset, self::CHUNK))]];
            }
        }
        return array_merge([['__ss_backup_stream__' => ['type' => 'start','lengths' => $lengths]]], $chunks, [['__ss_backup_stream__' => ['type' => 'end']]]);
    }
    private static function finish(string $table, array $columns, array $state, string $cells): void
    {
        global $wpdb;
        $original = $wpdb->get_var('SELECT @@SESSION.group_concat_max_len');
        if ($wpdb->last_error) {
            throw new Failure('Cannot inspect database aggregation limit.');
        }
        $maximum = max(4, ...array_map(static fn ($n) => (int)$n, $state['lengths']));
        try {
            Support::query('SET SESSION group_concat_max_len='.$maximum);
            // Assemble each value once in the database, never once per chunk in PHP or SQL.
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Identifiers come from inspected schema or owned recovery tables; cursors/limits are bounded integers and payloads are hex/prepared. See STATIC-ANALYSIS.md.
            $sizes = $wpdb->get_results('SELECT column_id,OCTET_LENGTH(GROUP_CONCAT(payload ORDER BY chunk_index SEPARATOR \'\')) AS bytes FROM '.Support::identifier($cells).' GROUP BY column_id ORDER BY column_id', ARRAY_A);
            if ($wpdb->last_error || count($sizes) !== count($columns)) {
                throw new Failure('Cannot verify assembled database values.');
            }
            foreach ($sizes as $i => $size) {
                $actual = $size['bytes'] === null ? null : (int)$size['bytes'];
                if ((int)$size['column_id'] !== $i || $actual !== $state['lengths'][$i]) {
                    throw new Failure('Database value aggregation was truncated. No live tables were changed.');
                }
            }
            $values = [];
            foreach (array_keys($columns) as $i) {
                $values[] = '(SELECT GROUP_CONCAT(payload ORDER BY chunk_index SEPARATOR \'\') FROM '.Support::identifier($cells).' WHERE column_id='.(int)$i.')';
            }
            Support::query('INSERT INTO '.Support::identifier($table).' ('.implode(',', array_map([Support::class,'identifier'], $columns)).') SELECT '.implode(',', $values));
        } finally {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Identifiers come from inspected schema or owned recovery tables; cursors/limits are bounded integers and payloads are hex/prepared. See STATIC-ANALYSIS.md.
            $wpdb->query('SET SESSION group_concat_max_len='.(int)$original);
        }
    }

}
