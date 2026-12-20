<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** What a repair of one workspace's theme blocks did, or would do on a dry run. */
final readonly class RepairResult
{
    /**
     * @param string $theme the theme in effect, by the name the site has for it
     * @param ?string $skipped why it looked at nothing: 'unchanged', 'busy', 'failed'; null = it looked
     * @param list<string> $added slugs of the blocks it added
     * @param list<string> $changed slugs of the blocks whose definition it changed
     * @param list<array{block:string,with:string,why:string,solve:string}> $conflicts what kept it from writing
     * @param bool $waiting a migration of one of the blocks runs or has failed: it wrote nothing and tries later
     */
    public function __construct(
        public string $theme,
        public ?string $skipped = null,
        public array $added = [],
        public array $changed = [],
        public array $conflicts = [],
        public bool $waiting = false,
        public ?string $error = null,
    ) {
    }
}
