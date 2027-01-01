<?php
namespace SSBackup;
defined('ABSPATH') || exit;

/** Session-owned database mutex complements flock on shared/multiple-node storage. */
final class WorkerLease extends \wpdb
{
    private string $leaseName = '';
    private int $owner = 0;
    private float $checked = 0;

    public static function acquire(): self
    {
        $db = new self(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $db->suppress_errors(true);
        $db->leaseName = 'ssvault:'.substr(hash('sha256', DB_NAME."\0".$GLOBALS['wpdb']->prefix), 0, 48);
        $result = $db->get_var($db->prepare('SELECT GET_LOCK(%s, 0)', $db->leaseName));
        if ((string)$result !== '1') {
            $db->close();
            if ((string)$result === '0') { throw new WorkerBusy('A backup worker owns the database lease. Try again shortly.'); }
            throw new Failure('Cannot acquire the database worker lease. Ask the database host to support session GET_LOCK; no backup data was changed.');
        }
        $db->owner = (int)$db->get_var('SELECT CONNECTION_ID()');
        $db->verify(true);
        return $db;
    }

    public function verify(bool $force = false): void
    {
        if (!$force && microtime(true) - $this->checked < 1) { return; }
        $owner = $this->get_var($this->prepare('SELECT IS_USED_LOCK(%s)', $this->leaseName));
        if ($this->last_error || (int)$owner !== $this->owner || $this->owner === 0) {
            throw new Failure('Worker database lease connection was lost. This worker stopped; restart from a fresh snapshot.');
        }
        $this->checked = microtime(true);
    }

    public function releaseLease(): void
    {
        try { $this->get_var($this->prepare('SELECT RELEASE_LOCK(%s)', $this->leaseName)); }
        catch (\Throwable $ignored) {}
        $this->close();
    }
    public function close()
    {
        // wpdb::prepare registers an object-bound query filter. Closing mysqli alone leaves it reachable.
        remove_filter('query', [$this, 'remove_placeholder_escape'], 0);
        return parent::close();
    }
    public function db_connect($allow_bail = true)
    {
        if (!parent::db_connect(false)) { throw new Failure('Cannot open worker lease connection. Check database connection limits.'); }
        return true;
    }
    public function check_connection($allow_bail = true)
    {
        throw new Failure('Worker lease connection was lost; reconnecting would lose mutual exclusion.');
    }
}
