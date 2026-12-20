<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/** What {@see ThemeCheck} found. Every path is relative to the theme's folder. */
final class ThemeCheckResult
{
    public const LEFT_OUT = 'Blocks and starter pages were left out. Check the theme files to see what needs fixing.';

    /**
     * @param list<ThemeProblem> $problems what refuses the theme
     * @param list<ThemeProblem> $notices what its owner should know
     * @param list<array{file:string,line:int,what:string}> $scripts what can run in a visitor's browser
     * @param list<string> $diskOnly the theme's own copies of the templates the rules never allow
     * @param array{templates:int,stylesheets:int,fonts:int} $counts files in the folder
     * @param list<ThemeProblem> $stops the first of $problems: what keeps the site from using it
     * @param list<ThemeProblem> $stopsWithPageCache those after them: what will, once the page cache
     *        is on; empty while it is, because $stops then holds them
     * @param list<ThemeProblem> $warnings CSS that defeats managed settings and the site's own rules
     *        miss, and links in it that find no file; the site delivers it as it is
     * @param list<ThemeProblem> $unread stylesheets that could not be read, which come after those in
     *        $problems: the check is not complete, and the site uses the theme without them
     * @param bool $tookTooLong it ran out of time, so most of the theme was not looked at
     * @param array{blocks:list<array{slug:string,label:string}>,pages:list<array{name:string,label:string,
     *        needs:list<array{id:string,label:string,enabled:bool}>}>} $parts each page with the extensions it
     *        needs, by name, and whether each is on here
     */
    public function __construct(
        public readonly array $problems,
        public readonly array $notices,
        public readonly array $scripts,
        public readonly array $diskOnly,
        public readonly array $counts,
        public readonly array $stops = [],
        public readonly array $stopsWithPageCache = [],
        public readonly array $warnings = [],
        public readonly array $unread = [],
        public readonly bool $tookTooLong = false,
        public readonly array $parts = ['blocks' => [], 'pages' => []],
        public readonly bool $partsOmitted = false,
        /** @var array<string,bool> Pack switches that affected page validation. Private to the review. */
        public readonly array $pageNeeds = [],
    ) {
    }

    /**
     * The whole answer for a theme whose check ran out of time ({@see CheckTime}).
     *
     * @param ?list<ThemeProblem> $stops what {@see ThemeCheck::stops()} says of a theme that the site has
     *        already, which being slow to check does not stop; null: it is new, and this refuses it
     * @param list<ThemeProblem> $unread
     */
    public static function tookTooLong(?array $stops = null, array $unread = []): self
    {
        $problem = new ThemeProblem('theme', 1, 'takes too long to check. Make it smaller, or split what is in it.');
        $counts = ['templates' => 0, 'stylesheets' => 0, 'fonts' => 0];
        return new self(
            [...($stops ?? []), ...$unread, $problem],
            [],
            [],
            [],
            $counts,
            $stops ?? [$problem],
            unread: $unread,
            tookTooLong: true,
        );
    }

    public function passes(): bool
    {
        return $this->problems === [];
    }

    /** @return list<ThemeProblem> the rest of $problems, which leave a theme on disk usable */
    public function templateProblems(): array
    {
        $others = count($this->stops) + count($this->stopsWithPageCache) + count($this->unread);
        return array_slice($this->problems, $others);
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
            'parts' => $this->parts,
            'stops' => $rows($this->stops),
            'stops_with_page_cache' => $rows($this->stopsWithPageCache),
            'warnings' => $rows($this->warnings),
            'unread' => $rows($this->unread),
        ];
    }
}
