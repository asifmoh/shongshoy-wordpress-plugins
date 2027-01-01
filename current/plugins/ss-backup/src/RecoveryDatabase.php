<?php

namespace SSBackup;

defined('ABSPATH') || exit;

/** Transactional writes must never retry one statement on a fresh autocommit connection. */
final class RecoveryDatabase
{
    private static ?RecoveryConnection $connection = null;

    public static function transaction(callable $operation)
    {
        global $wpdb;
        $control = $wpdb;
        if (!self::$connection) {
            self::$connection = new RecoveryConnection(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
            self::$connection->suppress_errors(true);
            self::$connection->set_prefix($control->prefix);
        }
        $writer = self::$connection;
        $wpdb = $writer;
        try {
            Support::query('START TRANSACTION');
            $result = $operation();
            Support::query('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            try {
                $writer->query('ROLLBACK');
            } catch (\Throwable $ignored) {
            }
            $writer->close();
            self::$connection = null;
            throw $error;
        } finally {
            $wpdb = $control;
        }
    }
}

final class RecoveryConnection extends \wpdb
{
    public function close()
    {
        // wpdb::prepare registers an object-bound query filter. Closing mysqli alone leaves it reachable.
        remove_filter('query', [$this, 'remove_placeholder_escape'], 0);
        return parent::close();
    }
    public function db_connect($allow_bail = true)
    {
        if (!parent::db_connect(false)) {
            throw new Failure('Cannot open a recovery transaction connection. Check database connection limits and retry.');
        }
        return true;
    }

    public function check_connection($allow_bail = true)
    {
        throw new Failure('Recovery database connection was lost. This batch cannot reconnect; Resume uses the last durable transaction checkpoint.');
    }
}
