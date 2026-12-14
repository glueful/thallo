<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use PHPUnit\Framework\Assert;

/** docs/internal/palette-lock-order.md as data: who writes, and which locks it says they take. */
final class LockOrderDoc
{
    /** @return array<string,array<string,string>> the rows of both tables by their first cell, each by column */
    public static function rows(): array
    {
        $rows = [];
        $columns = null;
        foreach (file(dirname(__DIR__, 2) . '/docs/internal/palette-lock-order.md', FILE_IGNORE_NEW_LINES) as $line) {
            if (!str_starts_with($line, '|')) {
                $columns = null;
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '|')));
            if ($columns === null) {
                $columns = $cells;
                Assert::assertContains('Live content', $columns, 'no column for the lock on live content');
            } elseif (!str_starts_with($cells[0], '--')) {
                Assert::assertCount(count($columns), $cells, $line);
                Assert::assertArrayNotHasKey($cells[0], $rows);
                $rows[$cells[0]] = array_combine($columns, $cells);
            }
        }
        return $rows;
    }

    /** Whether a row is about a class, by its name or by the path it describes. */
    public static function isAbout(string $class, array $row): bool
    {
        $where = ($row['Writer'] ?? $row['Class']) . ' ' . ($row['Path'] ?? '');
        return preg_match('/\b' . preg_quote($class, '/') . '\b/', $where) === 1;
    }
}
