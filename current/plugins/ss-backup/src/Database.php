<?php

namespace SSBackup;

defined('ABSPATH') || exit;

/** Schema validation and bounded, binary-safe database recovery. */
final class Database
{
    public static function tables(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SHOW FULL TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix).'%'), ARRAY_N);
        if ($wpdb->last_error || !$rows) {
            throw new Failure('Cannot enumerate site database tables.');
        }
        $out = [];
        foreach ($rows as $row) {
            if (($row[1] ?? '') !== 'BASE TABLE') {
                throw new Failure('Database views require database-native backup tooling.');
            }
            $out[] = $row[0];
        }
        sort($out, SORT_STRING);
        return $out;
    }
    public static function generated(string $extra): bool
    {
        return (bool)preg_match('/\b(?:VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', $extra);
    }
    public static function preflight(): void
    {
        foreach (self::tables() as $table) {
            self::schema($table);
        }
    }
    private static function requireTriggerVisibility(string $table): void
    {
        global $wpdb;
        $grants = $wpdb->get_col('SHOW GRANTS FOR CURRENT_USER');
        if ($wpdb->last_error) {
            throw new Failure('Cannot verify database trigger visibility. Ask your database administrator for TRIGGER inspection privileges.');
        }
        foreach ($grants as $grant) {
            if (!preg_match('/GRANT (.*?) ON (.*?) TO /i', $grant, $m)) {
                continue;
            }
            if (!preg_match('/\b(?:ALL PRIVILEGES|TRIGGER)\b/i', $m[1])) {
                continue;
            }
            $scope = explode('.', str_replace('`', '', $m[2]), 2);
            if (count($scope) === 2 && ($scope[0] === '*' || $scope[0] === DB_NAME) && ($scope[1] === '*' || $scope[1] === $table)) {
                return;
            }
        }
        throw new Failure('Trigger visibility cannot be established from direct grants. Ask your database administrator for a direct TRIGGER grant on this database or use database-native backup tooling.');
    }
    public static function inspect(string $table): array
    {
        return self::schema($table);
    }
    private static function schema(string $table): array
    {
        global $wpdb;
        self::requireTriggerVisibility($table);
        $triggers = $wpdb->get_results($wpdb->prepare('SHOW TRIGGERS WHERE `Table` = %s', $table), ARRAY_A);
        if ($wpdb->last_error) {
            throw new Failure('Cannot check database triggers; backup stopped safely.');
        }
        if ($triggers) {
            throw new Failure('A site table has database triggers. Use a database-native backup; automatic restore of triggers is not supported.');
        }
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Trusted discovered/owned identifiers are quoted; cursor/limits are validated integers and row values are prepared or hex literals. Dynamic export/restore SQL is documented in STATIC-ANALYSIS.md.
        $create = $wpdb->get_row('SHOW CREATE TABLE '.Support::identifier($table), ARRAY_N);
        if ($wpdb->last_error || !isset($create[1])) {
            throw new Failure('Cannot read table definition.');
        }
        self::stageDefinition($create[1], $table, 'ss_backup_preflight');
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Trusted discovered/owned identifiers are quoted; cursor/limits are validated integers and row values are prepared or hex literals. Dynamic export/restore SQL is documented in STATIC-ANALYSIS.md.
        $columns = $wpdb->get_results('SHOW FULL COLUMNS FROM '.Support::identifier($table), ARRAY_A);
        if ($wpdb->last_error || !$columns) {
            throw new Failure('Cannot inspect table columns.');
        }
        $names = [];
        $primary = [];
        $generated = [];
        $numeric = null;
        foreach ($columns as $column) {
            if (self::generated($column['Extra'] ?? '')) {
                $generated[] = $column['Field'];
                continue;
            }
            $names[] = $column['Field'];
            if (($column['Key'] ?? '') === 'PRI') {
                $primary[] = $column['Field'];
                if (preg_match('/^(?:tinyint|smallint|mediumint|int|bigint)\b/i', $column['Type'] ?? '')) {
                    $numeric = $column['Field'];
                }
            }
        }
        if (!$names) {
            throw new Failure('No writable database columns found.');
        }
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Discovered table identifier is escaped by identifier(); PRIMARY is a fixed metadata filter.
        $indexes = $wpdb->get_results('SHOW INDEX FROM '.Support::identifier($table)." WHERE Key_name='PRIMARY'", ARRAY_A);
        if ($wpdb->last_error) {
            throw new Failure('Cannot inspect the primary key order.');
        }
        usort($indexes, static fn ($a, $b) => (int)$a['Seq_in_index'] <=> (int)$b['Seq_in_index']);
        $primary = array_column($indexes, 'Column_name');
        if (array_diff($primary, $names)) {
            throw new Failure('A primary key uses unsupported generated or expression columns.');
        }
        return ['column_types' => array_column($columns, 'Type', 'Field'), 'collations' => array_column($columns, 'Collation', 'Field'), 'create' => $create[1], 'columns' => $names, 'generated_columns' => $generated, 'primary' => $primary, 'numeric_key' => count($primary) === 1 ? $numeric : null, 'file' => hash('sha256', $table).'.ndjson','files' => [hash('sha256', $table).'.ndjson'],'row_format' => 'stream-v1','rows' => 0,'digest' => str_repeat('0', 64)];
    }
    public static function stageDefinition(string $sql, string $original, string $stage): string
    {
        $head = 'CREATE TABLE '.Support::identifier($original);
        // Ignore quoted literals for feature validation; valid comments/default values can contain semicolons.
        $structure = preg_replace('/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"/s', "''", $sql);
        if (!str_starts_with($sql, $head.' (') || preg_match('/;|--|\/\*|\b(?:FOREIGN KEY|TABLESPACE|CONNECTION|DATA DIRECTORY|INDEX DIRECTORY|AS SELECT|TRIGGER)\b/i', $structure) || !preg_match('/\bENGINE\s*=\s*InnoDB\b/i', $structure)) {
            throw new Failure('Automatic restore supports plain InnoDB tables without foreign keys, triggers, views or external storage.');
        }
        return 'CREATE TABLE '.Support::identifier($stage).substr($sql, strlen($head));
    }
    public static function insertRows(string $table, array $columns, array $rows, ?string $timezone = null): void
    {
        self::restoreSession($timezone, static function () use ($table, $columns, $rows) {
            self::writeRows($table, $columns, $rows);
        });
    }
    public static function restoreSession(?string $timezone, callable $operation)
    {
        global $wpdb;
        $zone = $wpdb->get_var('SELECT @@SESSION.time_zone');
        $mode = $wpdb->get_var('SELECT @@SESSION.sql_mode');
        if ($wpdb->last_error) {
            throw new Failure('Cannot inspect database session state.');
        }
        if ($timezone !== null && $timezone !== '+00:00') {
            throw new Failure('Unsupported database snapshot time zone.');
        }
        try {
            if ($timezone !== null) {
                Support::query("SET SESSION time_zone='+00:00'");
            }
            if (!in_array('NO_AUTO_VALUE_ON_ZERO', explode(',', (string)$mode), true)) {
                Support::query("SET SESSION sql_mode=CONCAT_WS(',',@@SESSION.sql_mode,'NO_AUTO_VALUE_ON_ZERO')");
            }
            return $operation();
        } finally {
            $wpdb->query($wpdb->prepare('SET SESSION time_zone=%s', $zone));
            $wpdb->query($wpdb->prepare('SET SESSION sql_mode=%s', $mode));
        }
    }
    private static function writeRows(string $table, array $columns, array $rows): void
    {
        $limit = self::insertBudget();
        $tuples = [];
        $bytes = 0;
        $prefix = 'INSERT INTO '.Support::identifier($table).' ('.implode(',', array_map([Support::class,'identifier'], $columns)).') VALUES ';
        foreach ($rows as $row) {
            if (array_keys($row) !== $columns) {
                throw new Failure('Database row columns do not match its schema.');
            }
            $values = [];
            foreach ($columns as $name) {
                if ($row[$name] === null) {
                    $values[] = 'NULL';
                    continue;
                }
                if (!is_string($row[$name]) || ($value = base64_decode($row[$name], true)) === false) {
                    throw new Failure('Invalid row encoding.');
                }
                $values[] = "X'".bin2hex($value)."'";
            }
            $tuple = '('.implode(',', $values).')';
            if (strlen($prefix) + strlen($tuple) > $limit) {
                throw new Failure('A row exceeds the database INSERT packet budget. Use streamed recovery or ask the host to raise max_allowed_packet.');
            }
            if ($tuples && strlen($prefix) + $bytes + strlen($tuple) > $limit) {
                Support::query($prefix.implode(',', $tuples));
                $tuples = [];
                $bytes = 0;
            }
            $tuples[] = $tuple;
            $bytes += strlen($tuple) + 1;
        }
        if ($tuples) {
            Support::query($prefix.implode(',', $tuples));
        }
    }
    public static function insertBudget(): int
    {
        global $wpdb;
        $packet = (int)$wpdb->get_var('SELECT @@max_allowed_packet');
        if ($wpdb->last_error || $packet < 196608) {
            throw new Failure('Database recovery requires max_allowed_packet of at least 192 KiB.');
        }
        return min(262144, $packet - 16384);
    }
}
