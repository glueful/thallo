<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Glueful\Database\Connection;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeVersionConfirmation;
use Thallo\Render\Themes\ThemeChangeRefused;

/** The transaction decides. The next exclusive holder can finish either outcome on disk. */
final class WaitingVersions implements ThemeVersionConfirmation
{
    private const ORPHAN_AGE = 3600;

    private readonly ThemeRecords $records;

    /** @param ?\Closure(): \PDO $open */
    public function __construct(
        string $themesDir,
        private readonly Connection $db,
        private readonly ThemeChangeLock $lock,
        private readonly ?\Closure $open = null,
    ) {
        $this->records = new ThemeRecords($themesDir);
    }

    public function confirm(string $id, string $theme, string $version): void
    {
        if (!$this->db->hasActiveTransaction()) {
            throw new \LogicException('Confirm the version in the transaction that applies the theme change.');
        }
        // A holder that lost its lock in the instant before confirming can still commit a row after the next
        // holder discarded its note. Every note was settled when this change took the lock, so a row an hour old
        // has nothing left that could settle it.
        $this->db->table('theme_confirmations')
            ->where('confirmed_at', '<', gmdate('Y-m-d H:i:s', time() - self::ORPHAN_AGE))->delete();
        $this->db->table('theme_confirmations')->insert([
            'uuid' => $id,
            'theme' => $theme,
            'version' => $version,
            'confirmed_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Inside a transaction, a separate connection cannot see our own uncommitted confirmation. Outside one, the
     * site's connection answers: a note left by a crash must not cost every request a second connection.
     */
    public function isConfirmed(string $id): ?bool
    {
        try {
            if (!$this->db->hasActiveTransaction()) {
                return $this->db->table('theme_confirmations')->where('uuid', '=', $id)->first() !== null;
            }
            $pdo = $this->open === null ? $this->db->newPdo() : ($this->open)();
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
            $query = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM theme_confirmations WHERE uuid = ?)');
            if (!$query->execute([$id])) {
                return null;
            }
            $row = $query->fetch(\PDO::FETCH_NUM);
            return $row[0] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A reader can miss an uncommitted row. Before discarding files, let the unique index
     * wait for any insert still in flight. This probe never commits a row of its own.
     */
    private function decision(WaitingVersion $note): ?bool
    {
        try {
            $pdo = $this->open === null ? $this->db->newPdo() : ($this->open)();
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
            $pdo->beginTransaction();
            try {
                $pdo->exec("SET LOCAL lock_timeout = '500ms'");
                $probe = $pdo->prepare(
                    'INSERT INTO theme_confirmations (uuid, theme, version, confirmed_at) VALUES (?, ?, ?, now())'
                    . ' ON CONFLICT (uuid) DO NOTHING',
                );
                $probe->execute([$note->id, $note->theme, $note->version]);
                return $probe->rowCount() === 0;
            } finally {
                $pdo->rollBack();
            }
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    public function settle(?string $watch = null, ?bool &$outcome = null): array
    {
        $names = $this->records->waitingNames();
        if ($names === []) {
            return [];
        }
        $this->lock->assertHeld();
        if ($this->db->hasActiveTransaction()) {
            throw new \LogicException('Settle waiting versions only outside the change transaction.');
        }
        $changes = [];
        foreach ($names as $name) {
            $note = $this->records->waiting($name);
            if ($note === null) {
                continue;
            }
            $confirmed = $this->decision($note);
            if ($confirmed === null) {
                throw new ThemeChangeRefused(
                    ThemeChangeRefused::CHANGED,
                    'The database cannot say yet whether the last change of this theme was made. Try again.',
                );
            }
            if ($note->id === $watch) {
                $outcome = $confirmed;
            }
            $changes[] = [$note, $confirmed];
        }

        $settled = [];
        foreach ($changes as [$note, $confirmed]) {
            $name = $note->theme;
            $record = $this->records->read($name);
            $this->lock->assertHeld();
            if ($confirmed) {
                $next = ThemeRecord::withWaiting($record, $note);
                if ($next !== null && $next !== $record) {
                    $this->records->write($next);
                }
                $this->records->removeNote($name);
                $this->db->table('theme_confirmations')->where('uuid', '=', $note->id)->delete();
            } else {
                $this->records->removeNote($name);
                $this->discardCopy($note, $record);
            }
            $settled[] = $name;
        }
        return $settled;
    }

    private function discardCopy(WaitingVersion $note, ?ThemeRecord $record): void
    {
        $version = $note->version;
        if (
            !$note->isCopied || $record?->current === $version || $record?->previous === $version
            || in_array($version, $record->revisions ?? [], true) || isset($record->retired[$version])
        ) {
            return;
        }
        $dir = $this->records->versionDir($note->theme, $version);
        if (is_link(dirname($dir))) {
            return;
        }
        $lease = ThemeLease::takeAlone($dir);
        if ($lease === null) {
            return; // Ordinary cleanup can try again later.
        }
        try {
            ThemeFiles::remove($dir);
            ThemeFiles::remove(ThemeLease::file($dir));
        } finally {
            $lease->release();
        }
    }
}
