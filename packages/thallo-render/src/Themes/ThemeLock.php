<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Database\Connection;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * The lock on theme changes: a PostgreSQL advisory lock held by a database session, so that a process
 * that dies lets go of it (docs/internal/palette-lock-order.md).
 *
 * The session is opened for the lock alone and closed with it. The site's own connection may be
 * pooled, shared, or replaced by a new one in the middle of the work, and the lock would go with it
 * unnoticed.
 */
final class ThemeLock implements ThemeChangeLock
{
    private const POLL_MS = 100;

    /** @var 'exclusive'|'shared'|null how this process holds it now */
    private ?string $held = null;

    public function __construct(
        private readonly Connection $db,
        private readonly ThemeResolver $themes,
        private readonly ?LoggerInterface $logger = null,
        private readonly float $waitSeconds = 10.0,
    ) {
    }

    public function exclusive(callable $work): mixed
    {
        if ($this->held === 'shared') {
            // Two that each held it shared would wait for one another.
            throw new \LogicException('The lock on theme changes is held shared here; take it exclusively first.');
        }
        $fresh = function () use ($work): mixed {
            $this->themes->forget(); // and PHP's memory of the files with it
            try {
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

    /** @param 'exclusive'|'shared' $mode */
    private function holding(string $mode, callable $work): mixed
    {
        if ($this->db->hasActiveTransaction()) {
            throw new \LogicException(
                'The lock on theme changes is taken before any transaction (docs/internal/palette-lock-order.md).',
            );
        }
        $session = $this->acquire($mode);
        $this->held = $mode;
        try {
            return $work();
        } finally {
            $this->held = null;
            $this->release($session, $mode);
        }
    }

    private function acquire(string $mode): \PDO
    {
        $session = $this->db->newPdo();
        $try = 'SELECT pg_try_advisory_lock' . self::suffix($mode) . '(' . self::key() . ')';
        $deadline = microtime(true) + $this->waitSeconds;
        while ($session->query($try)->fetchColumn() !== true) {
            $left = $deadline - microtime(true);
            if ($left <= 0) {
                throw new ThemeChangeBusy();
            }
            usleep((int) min(self::POLL_MS * 1000, ceil($left * 1_000_000)));
        }
        return $session;
    }

    /** Whatever is wrong here, the work is done: its answer, or its own exception, is what counts. */
    private function release(\PDO $session, string $mode): void
    {
        try {
            $unlock = 'SELECT pg_advisory_unlock' . self::suffix($mode) . '(' . self::key() . ')';
            $wasHeld = $session->query($unlock)->fetchColumn() === true;
        } catch (\PDOException) {
            $wasHeld = false;
        }
        if (!$wasHeld) {
            $this->logger?->error(
                '[Thallo] The lock on theme changes was lost while one was running, so another may have run'
                    . ' at the same time. Check the themes on the Appearance page.',
            );
        }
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
