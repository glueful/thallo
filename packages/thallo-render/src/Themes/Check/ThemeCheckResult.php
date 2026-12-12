<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/** What {@see ThemeCheck} found. Every path is relative to the theme's folder. */
final class ThemeCheckResult
{
    /**
     * @param list<ThemeProblem> $problems what refuses the theme
     * @param list<ThemeProblem> $notices what its owner should know
     * @param list<array{file:string,line:int,what:string}> $scripts what can run in a visitor's browser
     * @param list<string> $diskOnly the theme's own copies of the templates the rules never allow
     * @param array{templates:int,stylesheets:int,fonts:int} $counts files in the folder
     */
    public function __construct(
        public readonly array $problems,
        public readonly array $notices,
        public readonly array $scripts,
        public readonly array $diskOnly,
        public readonly array $counts,
    ) {
    }

    public function passes(): bool
    {
        return $this->problems === [];
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        $rows = static fn (array $found): array => array_map(
            static fn (ThemeProblem $p): array => $p->toArray(),
            $found,
        );
        return [
            'passes' => $this->passes(),
            'problems' => $rows($this->problems),
            'notices' => $rows($this->notices),
            'scripts' => $this->scripts,
            'disk_only' => $this->diskOnly,
            'counts' => $this->counts,
        ];
    }
}
