<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

/**
 * `PDOStatement` subclass that counts every `execute()` call — installed via
 * `PDO::ATTR_STATEMENT_CLASS` on the suite connection's PDO (works on pgsql
 * exactly as on SQLite) to give query-count guard tests a ground-truth
 * statement count without the framework's debug-gated `QueryLogger`.
 *
 * Unlike the Commerce origin of this pattern (fresh in-memory SQLite per
 * test), thallo's suite shares ONE process-wide pgsql connection, so the
 * counter is cumulative: run any warm-up traffic first, SNAPSHOT `$count`,
 * then assert on the DELTA — never reset-to-zero-and-assert-absolute.
 * Restore `PDO::ATTR_STATEMENT_CLASS` to `\PDOStatement::class` in tearDown.
 */
final class CountingPdoStatement extends \PDOStatement
{
    public static int $count = 0;

    /** @var ?list<string> set it to [] to have each statement's SQL written down; null: none is */
    public static ?array $sql = null;

    /** @var ?\Closure(string): void is told of each statement before it runs; null: nobody is */
    public static ?\Closure $before = null;

    public function execute(?array $params = null): bool
    {
        self::$count++;
        if (self::$sql !== null) {
            self::$sql[] = $this->queryString;
        }
        self::$before === null ?: (self::$before)($this->queryString);

        return parent::execute($params);
    }
}
