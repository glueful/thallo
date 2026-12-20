<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use Thallo\Contracts\ThemeBlocks\RepairResult;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;

/** Says what was asked of it, and does nothing. */
final class RecordingThemeBlockRepairs implements ThemeBlockRepairs
{
    /** @var list<string> */
    public array $calls = [];

    public function run(bool $restoreDeleted = false, bool $dryRun = false): RepairResult
    {
        $this->calls[] = 'run';
        return new RepairResult('');
    }

    public function forWorkspace(string $workspace): RepairResult
    {
        $this->calls[] = "forWorkspace:{$workspace}";
        return new RepairResult('');
    }

    public function everywhere(?string $theme = null, bool $restoreDeleted = false, bool $dryRun = false): array
    {
        $this->calls[] = 'everywhere';
        return [];
    }

    public function everywhereIfChanged(): array
    {
        $this->calls[] = 'everywhereIfChanged';
        return [];
    }

    public function ifChanged(): RepairResult
    {
        $this->calls[] = 'ifChanged';
        return new RepairResult('', 'unchanged');
    }

    public function conflicts(): array
    {
        $this->calls[] = 'conflicts';
        return [];
    }

    public ?RepairResult $last = null;

    public function last(): ?RepairResult
    {
        $this->calls[] = 'last';
        return $this->last;
    }

    public function statusEverywhere(): array
    {
        $this->calls[] = 'statusEverywhere';
        return [];
    }
}
