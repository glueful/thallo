<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeText;

/**
 * Prints what a review or a check of a theme found. Every text in it may be the theme's own, so it is printed
 * as text: on one line, and with nothing in it that the terminal or the console would act on.
 */
final class ThemeReviewPrinter
{
    public function __construct(private readonly OutputInterface $out)
    {
    }

    /** What may go wrong comes first, and what the theme is after it. */
    public function review(ThemeReview $review): void
    {
        $shown = $review->toArray();
        $name = $review->destination;
        $isZip = $review->action === 'install' || $review->action === 'replace';
        if ($isZip) {
            $this->out->writeln('<comment>A theme can run code in your visitors\' browsers. Only install one if you '
                . 'trust where it came from.</comment>');
        } elseif ($review->action === 'delete') {
            $this->line("This deletes \"{$name}\" for good: every version of it, and the folder that somebody "
                . 'copied to the server, if it has one. It cannot be undone.');
        }
        $this->section('It would be live at once on:', self::liveOn($review));
        $card = $shown['card'];
        $this->out->writeln('');
        $this->line(implode('', [
            "{$card['title']}",
            $card['version'] === null ? '' : " {$card['version']}",
            $card['author'] === null ? '' : " by {$card['author']}",
            $review->source === null ? '' : ", a copy of {$review->source}",
            match ($review->action) {
                'replace' => ", in the place of \"{$name}\"",
                'restore' => ", the previous version of \"{$name}\"",
                'delete' => ", \"{$name}\"",
                default => ", as \"{$name}\"",
            },
        ]));
        if ($review->action !== 'delete') {
            // A version that came from a zip is held to the same when it is put back.
            $this->check($shown['check'], $isZip || ($review->action === 'restore' && !$review->installable()));
        }
        $this->blocks($shown['blocks'] ?? null);
        $this->section('It is in use:', $shown['in_use']);
        $this->section('Left out of the zip, because a site uses its own:', $shown['left_out']);
        $this->section($review->action === 'duplicate' ? 'About the copy:' : 'Please note:', $shown['notices']);
        $this->section(
            'What was changed in the Theme editor under this name, and does not work with this theme:',
            array_map(static fn (array $c): string => "{$c['file']}:{$c['line']} {$c['message']} (in "
                . self::called($c['workspace']) . ')', $shown['conflicts']),
            $shown['more']['conflicts'] ?? 0,
        );
        $this->section(
            $review->action === 'delete'
                ? 'Templates changed in the Theme editor under this name. They are switched off, and their history '
                    . 'stays:'
                : 'Templates changed in the Theme editor under this name, used in place of the theme\'s own:',
            array_map(static fn (array $o): string => implode(', ', $o['files'])
                . ($o['more'] > 0 ? ", and {$o['more']} more" : '') . ' (in ' . self::called($o['workspace']) . ')', [
                    ...$shown['overridden'],
                ]),
            $shown['more']['overridden'] ?? 0,
        );
    }

    /**
     * What a change does to the theme's blocks.
     *
     * @param ?array<string,list<array<string,mixed>>> $blocks {@see \Thallo\Render\Themes\ThemeGoingLivePlan::review()}
     */
    public function blocks(?array $blocks): void
    {
        if ($blocks === null) {
            return;
        }
        $more = $blocks['more'] ?? [];
        $andMore = static fn (string $key, array $rows): array => ($more[$key] ?? 0) > 0
            ? [...$rows, "And {$more[$key]} more."]
            : $rows;
        $in = static fn (?string $workspace): string => $workspace === null ? '' : " (in {$workspace})";
        $this->section(
            'Its blocks do not fit the ones the site has, so it cannot be used:',
            $andMore('conflicts', array_map(
                static fn (array $c): string => "{$c['why']} (in {$c['workspace']})",
                $blocks['conflicts'],
            )),
        );
        $this->section('New blocks:', $andMore('added', array_map(
            static fn (array $b): string => $b['label'] . $in($b['workspace'] ?? null),
            $blocks['added'],
        )));
        $this->section('Blocks that change:', $andMore('changed', array_merge(...array_map(
            static fn (array $b): array => $b['notices'] === []
                ? ["{$b['label']}: updated"]
                : array_map(static fn (string $n): string => "{$b['label']}: {$n}", $b['notices']),
            $blocks['changed'],
        ))));
        $this->section('Left out, because the site migrated them away:', $andMore('migrated_away', array_map(
            static fn (array $a): string => "{$a['label']} › {$a['field']}" . $in($a['workspace'] ?? null),
            $blocks['migrated_away'],
        )));
        $this->section('To fill in the next time they are published:', $andMore('lacking', array_map(
            static fn (array $l): string => self::count($l['pages'], 'published page')
                . ($l['pages'] === 1 ? ' has' : ' have') . " a {$l['label']} without a field that is now required"
                . $in($l['workspace']) . '. They stay published.',
            $blocks['lacking'],
        )));
    }

    /**
     * What the theme would hide: the blocks, and every place they are in.
     *
     * @param iterable<array<string,mixed>> $places as the rows of {@see ContentLoss} are
     */
    public function hidden(ContentLoss $loss, iterable $places): void
    {
        $this->section('This theme does not show these blocks, which the site shows now:', array_values($loss->blocks));
        ['seen' => $seen, 'drafts' => $drafts, 'saved_sections' => $sections] = $loss->totals;
        if ($seen + $drafts + $sections === 0) {
            $this->line('No content uses them.');
            return;
        }
        $this->out->writeln('');
        $this->line('They are used in ' . self::count($seen, 'place') . ' that visitors see, '
            . self::count($drafts, 'draft') . ' and ' . self::count($sections, 'saved section') . ':');
        foreach ($places as $place) {
            $this->line('  ' . implode('', [
                $place['title'] ?? $place['id'],
                $place['locale'] === null ? '' : " ({$place['locale']})",
                $place['workspace_name'] === null ? '' : " in \"{$place['workspace_name']}\"",
                ': ' . implode(', ', $place['blocks']),
                match (true) {
                    $place['scheduled_for'] !== null => ", to be published on {$place['scheduled_for']}",
                    $place['seen'] => '',
                    $place['source'] === 'saved_section' => ', a saved section',
                    default => ', a draft',
                },
            ]));
        }
    }

    /**
     * A starter page by its label, with what it needs, as the admin review says it: one that needs an extension
     * that is off here appears in the Templates library when it is switched on.
     *
     * @param array{label:string,needs?:list<array{label:string,enabled:bool}>} $page
     */
    public static function pageLine(array $page): string
    {
        $needs = $page['needs'] ?? [];
        if ($needs === []) {
            return $page['label'];
        }
        $named = implode(', ', array_column($needs, 'label'));
        $off = array_column(array_filter($needs, static fn (array $n): bool => !$n['enabled']), 'label');
        return $off === []
            ? "{$page['label']}: needs {$named}"
            : "{$page['label']}: needs {$named}. " . implode(', ', $off) . (count($off) === 1 ? ' is' : ' are')
                . ' off here, so it appears in the Templates library when switched on';
    }

    /**
     * @param array<string,mixed> $check {@see \Thallo\Render\Themes\Check\ThemeCheckResult::toArray()}
     * @param bool $isZip it has yet to be installed, which any problem stops; a theme on the site stays with some
     */
    public function check(array $check, bool $isZip): void
    {
        $counts = $check['counts'];
        $this->out->writeln(implode(', ', [
            self::count($counts['templates'], 'template'),
            self::count($counts['stylesheets'], 'stylesheet'),
            self::count($counts['fonts'], 'font'),
        ]));
        $this->section('Blocks this theme adds', array_column($check['parts']['blocks'] ?? [], 'label'));
        $this->section('Starter pages', array_map(self::pageLine(...), $check['parts']['pages'] ?? []));
        $place = static fn (array $p): string => "{$p['file']}:{$p['line']} {$p['message']}";
        $more = $check['more'] ?? [];
        // The rest of the problems: these three come first among them.
        $others = count($check['stops']) + count($check['stops_with_page_cache']) + count($check['unread']);
        $rules = 'Template rules';
        foreach ($check['problems'] as $problem) {
            if (preg_match('~^(blocks|pages)/~', $problem['file'])) {
                $rules = 'Template, block and page rules';
                break;
            }
        }
        foreach (
            [
                ['Stops the site using this theme:', 'stops', $check['stops']],
                [
                    'Stops the site using this theme once the page cache is on (RENDER_CACHE_ENABLED is off now):',
                    'stops_with_page_cache',
                    $check['stops_with_page_cache'],
                ],
                [
                    $isZip
                        ? 'Could not be checked (so the theme cannot be installed):'
                        : 'Could not be checked (the site uses the theme without them):',
                    'unread',
                    $check['unread'],
                ],
                [
                    $isZip
                        ? $rules . ' (a theme that breaks one cannot be installed):'
                        : $rules . ' (these do not take a copied theme off the site):',
                    'problems',
                    array_slice($check['problems'], $others),
                ],
                ['CSS to look at (these do not stop the site using the theme):', 'warnings', $check['warnings']],
                ['Worth knowing:', 'notices', $check['notices']],
            ] as [$title, $key, $found]
        ) {
            $this->section($title, array_map($place, $found), $found === [] ? 0 : $more[$key] ?? 0);
        }
        $this->section("Runs in your visitors' browsers (what could be found):", array_map(
            static fn (array $s): string => "{$s['file']}:{$s['line']} {$s['what']}",
            $check['scripts'],
        ), $more['scripts'] ?? 0);
        $this->section(
            'Not checked, because the template rules never allow them:',
            $check['disk_only'],
            $more['disk_only'] ?? 0,
        );
    }

    /** @param list<string> $lines */
    public function section(string $title, array $lines, int $more = 0): void
    {
        if ($lines === []) {
            return;
        }
        $this->out->writeln(['', $title]);
        foreach ($lines as $line) {
            $this->line('  ' . $line);
        }
        $more === 0 ?: $this->line("  and {$more} more");
    }

    /**
     * Who would have the theme at once. Of a new one also who has chosen its name, and would have it later.
     *
     * @return list<string>
     */
    public static function liveOn(ThemeReview $review): array
    {
        $shown = $review->toArray();
        $names = [];
        $reserved = in_array($review->action, ['install', 'duplicate'], true) ? $shown['reserved'] : null;
        $chose = $reserved['workspaces'] ?? [];
        foreach ([...array_column($shown['goes_live_on'], 'workspace'), ...$chose] as $workspace) {
            $names[(string) $workspace['uuid']] = self::called($workspace);
        }
        $isRenderTheme = $reserved['render_theme'] ?? false;
        return [...array_values($names), ...($isRenderTheme ? ['wherever RENDER_THEME is used'] : [])];
    }

    public static function count(int $number, string $what): string
    {
        return "{$number} {$what}" . ($number === 1 ? '' : 's');
    }

    /** @param array<string,mixed> $workspace */
    private static function called(array $workspace): string
    {
        $name = $workspace['name'] === null ? 'this site' : "\"{$workspace['name']}\"";
        return $workspace['active'] ? $name : "{$name} (not active now)";
    }

    private function line(string $text): void
    {
        $indent = str_repeat(' ', strspn($text, ' '));
        $this->out->writeln($indent . OutputFormatter::escape(ThemeText::plain($text)));
    }
}
