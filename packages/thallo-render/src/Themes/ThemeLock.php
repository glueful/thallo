<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Database\Connection;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeLog;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * The lock on theme changes: a PostgreSQL advisory lock held by a transaction that does nothing else,
 * so that a process that dies lets go of it (docs/internal/palette-lock-order.md).
 *
 * The transaction has a connection of its own, opened for the lock and closed with it. The work runs
 * transactions on the site's connection, which may also be replaced by a new one in the middle of it.
 * A lock of the session, not of a transaction, would stay behind where a pooler such as PgBouncer
 * gives each transaction another session.
 */
final class ThemeLock implements ThemeChangeLock
{
    private const POLL_MS = 100;

    /** @var 'exclusive'|'shared'|null how this process holds it now */
    private ?string $held = null;

    /** The connection whose transaction holds it; null while none does. */
    private ?\PDO $session = null;

    public function __construct(
        private readonly Connection $db,
        private readonly ThemeResolver $themes,
        private readonly ?LoggerInterface $logger = null,
        private readonly float $waitSeconds = 10.0,
        private readonly ?\Closure $settle = null,
    ) {
    }

    public function exclusive(callable $work): mixed
    {
        if ($this->held === 'shared') {
            // Two that each held it shared would wait for one another.
            throw new \LogicException('The lock on theme changes is held shared here; take it exclusively first.');
        }
        $outer = $this->held === null;
        $fresh = function () use ($work, $outer): mixed {
            $this->themes->forget(); // and PHP's memory of the files with it
            try {
                if ($outer && $this->settle !== null) {
                    try {
                        ($this->settle)();
                    } catch (ThemeConfigError $e) {
                        throw new ThemeChangeRefused(
                            ThemeChangeRefused::CHANGED,
                            'The last theme change cannot be read. Run thallo:doctor to check the theme files.',
                            previous: $e,
                        );
                    }
                }
                return $work();
            } finally {
                $this->themes->forget();
            }
        };
        return $this->held === 'exclusive' ? $fresh() : $this->holding('exclusive', $fresh);
    }

    public function shared(callable $work): mixed
    {
        return $this->held !== null ? $work() : $this->holding('shared', function () use ($work): mixed {
            $this->themes->forget();
            return $work();
        });
    }

    public function assertHeld(): void
    {
        if ($this->held !== 'exclusive' || $this->session === null) {
            throw new \LogicException('The lock on theme changes is not held exclusively here.');
        }
        try {
            $isHeld = self::isHeldOn($this->session, 'exclusive');
        } catch (\PDOException $e) {
            throw new ThemeChangeLockLost($e);
        }
        if (!$isHeld) {
            throw new ThemeChangeLockLost();
        }
    }

    /** @param 'exclusive'|'shared' $mode */
    private function holding(string $mode, callable $work): mixed
    {
        if ($this->db->hasActiveTransaction()) {
            throw new \LogicException(
                'The lock on theme changes is taken before any transaction (docs/internal/palette-lock-order.md).',
            );
        }
        $session = $this->session = $this->acquire($mode);
        $this->held = $mode;
        try {
            return $work();
        } finally {
            $this->held = $this->session = null;
            $this->release($session, $mode);
        }
    }

    /** @return \PDO a connection with an open transaction, which holds it until that ends */
    private function acquire(string $mode): \PDO
    {
        $deadline = hrtime(true) + (int) ($this->waitSeconds * 1e9); // whatever is done to the clock
        $isTaken = false;
        try {
            $session = $this->db->newPdo();
            // A statement prepared on the server would stay behind a pooler too.
            $session->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
            self::begin($session);
            $try = 'SELECT pg_try_advisory_xact_lock' . self::suffix($mode) . '(' . self::key() . ')';
            while ($session->query($try)->fetchColumn() !== true) {
                $isTaken = true;
                $session->rollBack(); // so a pooler can give the connection to others meanwhile
                $left = $deadline - hrtime(true);
                if ($left <= 0) {
                    throw new ThemeChangeBusy();
                }
                usleep((int) min(self::POLL_MS * 1000, ceil($left / 1000)));
                self::begin($session);
            }
        } catch (\PDOException $e) {
            // The host's limit on connections, say, or a pooler that refuses one of these statements.
            // Some of the callers can do without the lock, but not once another is known to hold it.
            ThemeLog::warning(
                $this->logger,
                'The database did not answer for the lock on theme changes: ' . $e->getMessage(),
            );
            throw $isTaken ? new ThemeChangeBusy() : new ThemeChangeLockUnavailable($e);
        }
        return $session;
    }

    private static function begin(\PDO $session): void
    {
        $session->beginTransaction();
        // Whatever the host's default: so each statement's snapshot ends with it, and the open
        // transaction keeps no old rows from being cleared out.
        $session->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        // It stands idle for as long as the work takes, which is the purpose. These would end it, and
        // let another change in. The second is new in PostgreSQL 17.
        $session->exec("SELECT set_config(name, '0', true) FROM pg_settings"
            . " WHERE name IN ('idle_in_transaction_session_timeout', 'transaction_timeout')");
    }

    /** Whatever is wrong here, the work is done: its answer, or its own exception, is what counts. */
    private function release(\PDO $session, string $mode): void
    {
        $wasHeld = false;
        try {
            $wasHeld = self::isHeldOn($session, $mode);
            $session->commit(); // lets go of it
        } catch (\PDOException) {
            // The connection is gone, and the lock with it.
        }
        if (!$wasHeld) {
            ThemeLog::error(
                $this->logger,
                'The lock on theme changes was lost while one was running, so another may have run'
                    . ' at the same time. Check the themes on the Appearance page.',
            );
        }
    }

    /** @param 'exclusive'|'shared' $mode */
    private static function isHeldOn(\PDO $session, string $mode): bool
    {
        return $session->query(
            "SELECT EXISTS (SELECT 1 FROM pg_locks WHERE pid = pg_backend_pid() AND locktype = 'advisory'"
                . ' AND database = (SELECT oid FROM pg_database WHERE datname = current_database())'
                . ' AND classid = 0 AND objid = ' . self::key() . ' AND objsubid = 1'
                . " AND mode = '" . ($mode === 'shared' ? 'ShareLock' : 'ExclusiveLock') . "' AND granted)",
        )->fetchColumn() === true;
    }

    private static function suffix(string $mode): string
    {
        return $mode === 'shared' ? '_shared' : '';
    }

    private static function key(): int
    {
        return crc32('thallo:themes') & 0x7FFFFFFF;
    }
}
