<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Database\Connection;
use Thallo\Contracts\Content\LiveContentLock;

/** The site's own lock on live content, on a connection that the server ends at one moment of a file change. */
final class LosesItsConnection implements LiveContentLock
{
    /**
     * @param ?LiveContentLock $real null: it may not be asked for at all
     * @param string $when 'before the check', 'after it', 'right after the write' or 'at the commit'
     * @param \Closure(): void $written is called after each time that the change ran
     * @param ?\Closure(): void $before what happens just before the lock is asked for
     */
    public function __construct(
        private readonly ?LiveContentLock $real,
        private readonly Connection $db,
        private readonly string $when,
        private readonly \Closure $written,
        private readonly ?\Closure $before = null,
    ) {
    }

    public function whileWriting(callable $write): mixed
    {
        throw new \LogicException('A change of files writes no content.');
    }

    public function whileNobodyWrites(callable $work): mixed
    {
        throw new \LogicException('Files are not changed inside a transaction that may be repeated.');
    }

    public function changeFilesWhileNobodyWrites(callable $check, callable $change, ?callable $wasLost = null): mixed
    {
        if ($this->real === null) {
            throw new \LogicException('Nobody who publishes has to wait for this.');
        }
        $this->before === null ?: ($this->before)();
        return $this->real->changeFilesWhileNobodyWrites(
            function () use ($check): void {
                $this->when !== 'before the check' ?: $this->endSession();
                $check();
                $this->when !== 'after it' ?: $this->endSession();
                $this->when !== 'at the commit' ?: $this->endSessionAtCommit();
            },
            function () use ($change): mixed {
                $answer = $change();
                ($this->written)();
                $this->when !== 'right after the write' ?: $this->endSession();
                return $answer;
            },
            $wasLost,
        );
    }

    private function endSession(): void
    {
        $pid = (int) $this->db->getPDO()->query('SELECT pg_backend_pid()')->fetchColumn();
        $pdo = (new Connection())->getPDO();
        $pdo->query("SELECT pg_terminate_backend({$pid})")->fetchColumn();
        $until = microtime(true) + 5;
        while ($pdo->query("SELECT count(*) FROM pg_stat_activity WHERE pid = {$pid}")->fetchColumn() !== 0) {
            if (microtime(true) > $until) {
                throw new \LogicException('The session did not end.');
            }
            usleep(10_000);
        }
    }

    /** The server ends it when the transaction commits, and not before. */
    private function endSessionAtCommit(): void
    {
        $this->db->getPDO()->exec(
            'CREATE TEMP TABLE last_words (n int) ON COMMIT DROP;'
            . ' CREATE FUNCTION pg_temp.end_session() RETURNS trigger LANGUAGE plpgsql AS'
            . ' $$ BEGIN PERFORM pg_terminate_backend(pg_backend_pid()); PERFORM pg_sleep(1); RETURN NULL; END $$;'
            . ' CREATE CONSTRAINT TRIGGER at_commit AFTER INSERT ON last_words DEFERRABLE INITIALLY DEFERRED'
            . ' FOR EACH ROW EXECUTE FUNCTION pg_temp.end_session();'
            . ' INSERT INTO last_words VALUES (1)',
        );
    }
}
