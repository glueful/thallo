<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content\Palette;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\LockOrderDoc;

/**
 * Custom palette spec §4.6: docs/internal/palette-lock-order.md names every class that writes a
 * block-bearing table, so a new writer cannot appear without being placed in the lock order and
 * marked fenced or justified. The same for the lock on live content: a change of theme that could hide
 * something relies on every writer of what visitors see taking it.
 */
final class LockOrderDocTest extends TestCase
{
    private const TABLES = 'entry_drafts|entry_versions|entry_publications|regions|layouts|saved_sections'
        . '|style_classes';

    public function testEveryDocumentWriterIsInTheInventory(): void
    {
        $root = dirname(__DIR__, 4);
        $doc = (string) file_get_contents($root . '/docs/internal/palette-lock-order.md');
        $missing = [];
        foreach (['core/src', 'packages'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($files as $file) {
                $path = $file->getPathname();
                if (!$file->isFile() || $file->getExtension() !== 'php' || str_contains($path, '/tests/')) {
                    continue;
                }
                $src = (string) file_get_contents($path);
                $pattern = "/(?:table\\('(?:" . self::TABLES . ")'\\)[^;]*->(?:update|insert)\\("
                    . "|(?:UPDATE|INSERT INTO)\\s+(?:" . self::TABLES . ")\\b)/s";
                if (preg_match($pattern, $src) !== 1) {
                    continue;
                }
                $class = basename($path, '.php');
                if (!str_contains($doc, $class)) {
                    $missing[] = $class;
                }
            }
        }
        sort($missing);
        self::assertSame([], $missing, 'add each writer of block-bearing tables to '
            . 'docs/internal/palette-lock-order.md');
    }

    /** What visitors see, and what decides when they do. */
    private const LIVE_TABLES = 'entries|entry_drafts|entry_versions|entry_publications|entry_schedules|regions'
        . '|layouts';

    public function testEveryRowSaysWhetherItTakesTheLockOnLiveContent(): void
    {
        $rows = LockOrderDoc::rows();
        self::assertGreaterThan(40, count($rows));
        $yes = array_keys(array_filter(
            $rows,
            static fn (array $row): bool => str_starts_with($row['Live content'], 'yes'),
        ));
        foreach ($rows as $name => $row) {
            self::assertMatchesRegularExpression('/^(yes|yes, through \S.*|no: \S.*)$/', $row['Live content'], $name);
            if (str_starts_with($row['Live content'], 'yes, through ')) {
                $through = explode(', ', substr($row['Live content'], strlen('yes, through ')));
                self::assertSame([], array_diff($through, $yes), "{$name}: no such row, or it does not take it");
            }
        }
    }

    public function testEveryWriterOfLiveContentTakesTheLockOrSaysWhyNot(): void
    {
        $wrong = [];
        $rows = LockOrderDoc::rows();
        $writers = self::writersOfLiveContent();
        self::assertArrayHasKey('VersionRepository', $writers);
        foreach ($writers as $class => $source) {
            $named = array_filter($rows, static fn (array $row): bool => LockOrderDoc::isAbout($class, $row));
            $takesIt = array_filter($named, static fn (array $row): bool => $row['Live content'] === 'yes');
            if ($named === []) {
                $wrong[] = "{$class} is in no row";
            } elseif ($takesIt !== [] && !str_contains($source, 'LiveWrite::under(')) {
                $wrong[] = "{$class} is said to take the lock, and does not";
            } elseif ($takesIt === [] && str_contains($source, 'LiveWrite::under(')) {
                $wrong[] = "{$class} takes the lock, and no row says so";
            }
        }
        self::assertSame([], $wrong, 'see docs/internal/palette-lock-order.md');
    }

    /** @return array<string,string> class => source */
    private static function writersOfLiveContent(): array
    {
        $root = dirname(__DIR__, 4);
        $tables = self::LIVE_TABLES;
        $pattern = "/(?:table\\('(?:{$tables})'\\)[^;]*->(?:update|insert|upsert|delete|forceDelete)\\("
            . "|(?:UPDATE|INSERT INTO|DELETE FROM)\\s+(?:{$tables})\\b)/s";
        $writers = [];
        foreach (['core/src', 'packages'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}"));
            foreach ($files as $file) {
                $path = $file->getPathname();
                if (!$file->isFile() || $file->getExtension() !== 'php' || str_contains($path, '/tests/')) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                if (preg_match($pattern, $source) === 1) {
                    $writers[basename($path, '.php')] = $source;
                }
            }
        }
        return $writers;
    }
}
