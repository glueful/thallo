<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

/**
 * A connection through a pooler in transaction mode, as PgBouncer has it: a transaction stays on one
 * server, and every statement outside one goes to the next.
 */
final class TransactionPooler extends \PDO
{
    private int $next = 0;
    private ?\PDO $inTransaction = null;

    /** @param list<\PDO> $servers */
    public function __construct(private readonly array $servers)
    {
    }

    public function beginTransaction(): bool
    {
        $this->inTransaction = $this->server();
        return $this->inTransaction->beginTransaction();
    }

    public function commit(): bool
    {
        [$server, $this->inTransaction] = [$this->server(), null];
        return $server->commit();
    }

    public function rollBack(): bool
    {
        [$server, $this->inTransaction] = [$this->server(), null];
        return $server->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction !== null;
    }

    public function exec(string $statement): int|false
    {
        return $this->server()->exec($statement);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        return $this->server()->query($query);
    }

    /** How the client speaks is the same whichever server answers. */
    public function setAttribute(int $attribute, mixed $value): bool
    {
        foreach ($this->servers as $server) {
            $server->setAttribute($attribute, $value);
        }
        return true;
    }

    private function server(): \PDO
    {
        return $this->inTransaction ?? $this->servers[$this->next++ % count($this->servers)];
    }
}
