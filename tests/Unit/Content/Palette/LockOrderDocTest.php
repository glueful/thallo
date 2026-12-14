<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content\Palette;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\LockOrderDoc;

/**
 * Custom palette spec §4.6: docs/internal/palette-lock-order.md names every class that writes a
 * block-bearing table, so a new writer cannot appear without being placed in the lock order and
 * marked fenced or justified. The same for the lock on live content: a change of theme that could hide
 * something relies on every writer of what visitors see taking it, method by method.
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

    /** One method that takes the lock says nothing about the next one in its class. */
    public function testEveryMethodThatWritesLiveContentTakesTheLockOrSaysWhyNot(): void
    {
        $without = [];
        foreach (LockOrderDoc::rows() as $row) {
            if (str_starts_with($row['Live content'], 'no: ') && isset($row['Path'])) {
                // "EntryRepository::createEntry", and "ScheduleRepository::cancel / markOutcome"
                preg_match_all('#(\w+)::(\w+(?: / \w+)*)#', $row['Path'], $paths, PREG_SET_ORDER);
                foreach ($paths as [, $class, $methods]) {
                    foreach (explode(' / ', $methods) as $method) {
                        $without[] = "{$class}::{$method}";
                    }
                }
            }
        }
        $found = [];
        foreach (self::writersOfLiveContent() as $class => $source) {
            foreach (self::writesWithoutTheLock($source) as $method) {
                $found[] = "{$class}::{$method}";
            }
        }
        self::assertContains('VersionRepository::annotate', $found);
        self::assertSame([], array_values(array_diff($found, $without)), 'take it with LiveWrite::under(), or say in '
            . 'a row of docs/internal/palette-lock-order.md why not');
    }

    public function testAMethodIsNotCoveredByAnotherOneOfItsClass(): void
    {
        $source = <<<'PHP'
            <?php
            final class Writer
            {
                public function locked(): void
                {
                    LiveWrite::under($this->live, fn () => $this->db->table('regions')->update([]));
                }

                public function forgotten(): void
                {
                    $this->db->table('regions')->where('slug', '=', 'footer')->update([]);
                }

                public function through(): void
                {
                    LiveWrite::under($this->live, fn () => $this->inner());
                }

                private function inner(): void
                {
                    $this->db->table('layouts')->insert([]);
                }

                public function half(): void
                {
                    LiveWrite::under($this->live, fn () => $this->shared());
                }

                public function otherHalf(): void
                {
                    $this->shared();
                }

                private function shared(): void
                {
                    $this->db->getPDO()->exec('DELETE FROM entry_schedules');
                }

                public function wrapped(): void
                {
                    $this->write(fn () => $this->db->table('entries')->delete());
                }

                private function write(callable $write): mixed
                {
                    return LiveWrite::under($this->live, $write);
                }
            }
            PHP;
        self::assertSame(['forgotten', 'shared'], self::writesWithoutTheLock($source));
    }

    /**
     * The methods that write live content and do not take the lock. One that only others of its class can call is
     * covered where each of them takes it; so is one that writes through a method that does nothing else.
     *
     * @return list<string>
     */
    private static function writesWithoutTheLock(string $source): array
    {
        $methods = [];
        $start = '/^\s*(?=(?:(?:final|abstract|public|protected|private|static) )+function )/m';
        foreach (array_slice((array) preg_split($start, $source), 1) as $method) {
            preg_match('/function &?(\w+)/', (string) $method, $name);
            $methods[$name[1]] = (string) $method;
        }
        $locks = array_filter($methods, static fn (string $of): bool => str_contains($of, 'LiveWrite::under('));
        $wrappers = array_keys(array_filter(
            $locks,
            static fn (string $of): bool => preg_match('/LiveWrite::under\(\$this->live, \$\w+\)/', $of) === 1
                && preg_match('/function \w+\(callable \$\w+\)/', $of) === 1,
        ));
        $calls = static fn (string $of, string $name): bool => str_contains($of, "\$this->{$name}(");
        $without = [];
        foreach ($methods as $name => $body) {
            if (preg_match(self::writes(), $body) !== 1 || isset($locks[$name])) {
                continue;
            }
            $callers = array_filter($methods, static fn (string $of): bool => $calls($of, $name));
            $isCovered = preg_match('/^(?:static )?private /', $body) === 1
                && $callers !== [] && array_diff_key($callers, $locks) === [];
            $isWrapped = array_filter($wrappers, static fn (string $wrapper): bool => $calls($body, $wrapper)) !== [];
            if (!$isCovered && !$isWrapped) {
                $without[] = $name;
            }
        }
        return $without;
    }

    private static function writes(): string
    {
        $tables = self::LIVE_TABLES;
        return "/(?:table\\('(?:{$tables})'\\)[^;]*->(?:update|insert|insertBatch|upsert|delete|forceDelete)\\("
            . "|(?:UPDATE|INSERT INTO|DELETE FROM)\\s+(?:{$tables})\\b)/s";
    }

    /** @return array<string,string> class => source */
    private static function writersOfLiveContent(): array
    {
        $root = dirname(__DIR__, 4);
        $pattern = self::writes();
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
