<?php

declare(strict_types=1);

namespace Thallo\Render\Theme;

use Thallo\Contracts\Style\Palette;

/**
 * Theme-color config (theme-color-config spec §3): maps a closed accent/neutral
 * family pair to concrete design-token hex, light + dark. Pure + static — no CSS
 * is emitted for the frozen default pair (blue/slate), which lives canonically in
 * site.css. Every value comes from Tailwind's published palette EXCEPT the slate
 * rows, which reproduce the shipped site.css values byte-for-byte.
 */
final class ThemeColors
{
    public const DEFAULT_ACCENT = 'blue';
    public const DEFAULT_NEUTRAL = 'slate';

    /** @var list<string> */
    public const ACCENTS = [
        'red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal',
        'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose',
    ];

    /** @var list<string> */
    public const NEUTRALS = ['slate', 'gray', 'zinc', 'neutral', 'stone'];

    /** The palette's custom neutral keys → the variables they set (custom palette spec §3.3). */
    private const CUSTOM_VARS = [
        'bg' => '--bg', 'surface' => '--surface', 'surface_2' => '--surface-2',
        'ink' => '--ink', 'muted' => '--muted', 'line' => '--line',
    ];

    /**
     * Accent fill per family: [light, dark]. A family's accent-ink is always white (a brand
     * hex instead gets white or black, whichever reads; see accentVars()), so
     * light-hued families (amber/yellow/lime) use DARKER stops to keep white text
     * at AA — enforced by ThemeColorsTest::testWhiteAccentInkMeetsContrast...
     * @var array<string,array{0:string,1:string}>
     */
    private const ACCENT = [
        // Light stop is chosen so white --accent-ink meets WCAG AA on the fill;
        // bright hues use their 700 stop (contrast checked in ThemeColorsTest).
        'red'     => ['#dc2626', '#ef4444'],
        'orange'  => ['#c2410c', '#f97316'], // orange-700/500
        'amber'   => ['#b45309', '#d97706'], // amber-700/600
        'yellow'  => ['#a16207', '#ca8a04'], // yellow-700/600
        'lime'    => ['#4d7c0f', '#65a30d'], // lime-700/600
        'green'   => ['#15803d', '#22c55e'], // green-700/500
        'emerald' => ['#047857', '#10b981'], // emerald-700/500
        'teal'    => ['#0f766e', '#14b8a6'], // teal-700/500
        'cyan'    => ['#0e7490', '#06b6d4'], // cyan-700/500
        'sky'     => ['#0369a1', '#0ea5e9'], // sky-700/500
        'blue'    => ['#2563eb', '#3b82f6'],
        'indigo'  => ['#4f46e5', '#6366f1'],
        'violet'  => ['#7c3aed', '#8b5cf6'],
        'purple'  => ['#9333ea', '#a855f7'],
        'fuchsia' => ['#c026d3', '#d946ef'],
        'pink'    => ['#db2777', '#ec4899'],
        'rose'    => ['#e11d48', '#f43f5e'],
    ];

    /**
     * Neutral token stops per family (light): bg is always white; other stops
     * follow 50/100/900/500/200. slate is frozen to the shipped site.css values.
     * @var array<string,array<string,string>>
     */
    // phpcs:disable Generic.Files.LineLength.TooLong -- intentional one-line-per-family palette tables
    private const NEUTRAL_LIGHT = [
        'slate'   => ['--bg' => '#ffffff', '--surface' => '#f6f7f9', '--surface-2' => '#eef0f4', '--ink' => '#0f172a', '--muted' => '#64748b', '--line' => '#e2e8f0'],
        'gray'    => ['--bg' => '#ffffff', '--surface' => '#f9fafb', '--surface-2' => '#f3f4f6', '--ink' => '#111827', '--muted' => '#6b7280', '--line' => '#e5e7eb'],
        'zinc'    => ['--bg' => '#ffffff', '--surface' => '#fafafa', '--surface-2' => '#f4f4f5', '--ink' => '#18181b', '--muted' => '#71717a', '--line' => '#e4e4e7'],
        'neutral' => ['--bg' => '#ffffff', '--surface' => '#fafafa', '--surface-2' => '#f5f5f5', '--ink' => '#171717', '--muted' => '#737373', '--line' => '#e5e5e5'],
        'stone'   => ['--bg' => '#ffffff', '--surface' => '#fafaf9', '--surface-2' => '#f5f5f4', '--ink' => '#1c1917', '--muted' => '#78716c', '--line' => '#e7e5e4'],
    ];

    /**
     * Neutral token stops per family (dark): slate is frozen to site.css; non-slate
     * families use bg=950 surface=900 surface-2=800 ink=200 muted=400 line=800.
     * @var array<string,array<string,string>>
     */
    private const NEUTRAL_DARK = [
        'slate'   => ['--bg' => '#0b1120', '--surface' => '#111a2e', '--surface-2' => '#16213a', '--ink' => '#e2e8f0', '--muted' => '#94a3b8', '--line' => '#1e293b'],
        'gray'    => ['--bg' => '#030712', '--surface' => '#111827', '--surface-2' => '#1f2937', '--ink' => '#e5e7eb', '--muted' => '#9ca3af', '--line' => '#1f2937'],
        'zinc'    => ['--bg' => '#09090b', '--surface' => '#18181b', '--surface-2' => '#27272a', '--ink' => '#e4e4e7', '--muted' => '#a1a1aa', '--line' => '#27272a'],
        'neutral' => ['--bg' => '#0a0a0a', '--surface' => '#171717', '--surface-2' => '#262626', '--ink' => '#e5e5e5', '--muted' => '#a3a3a3', '--line' => '#262626'],
        'stone'   => ['--bg' => '#0c0a09', '--surface' => '#1c1917', '--surface-2' => '#292524', '--ink' => '#e7e5e4', '--muted' => '#a8a29e', '--line' => '#292524'],
    ];
    // phpcs:enable Generic.Files.LineLength.TooLong

    public static function normalizeAccent(string $v): ?string
    {
        return in_array($v, self::ACCENTS, true) ? $v : null;
    }

    /**
     * The SITE's accent: one of the families, or the site's own brand colour as a hex (`#rgb` is
     * written out). Only the site-wide accent may be a hex — a scoped skin's class is built from
     * the accent's name ({@see skinClass()}), so {@see normalizeAccent()} stays families only.
     * The shape is held exactly, because the value is written into a stylesheet.
     */
    public static function normalizeSiteAccent(string $v): ?string
    {
        if (in_array($v, self::ACCENTS, true)) {
            return $v;
        }
        if (preg_match('/\A#([0-9a-f]{3}|[0-9a-f]{6})\z/i', $v, $m) !== 1) {
            return null;
        }
        $hex = strtolower($m[1]);
        return '#' . (strlen($hex) === 3 ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex);
    }

    /** The WCAG contrast ratio of two `#rrggbb` colours, 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function normalizeNeutral(string $v): ?string
    {
        return in_array($v, self::NEUTRALS, true) ? $v : null;
    }

    /**
     * The 8 token values for a validated pair in one mode ('light'|'dark').
     *
     * @return array<string,string>
     */
    public static function tokens(string $accent, string $neutral, string $mode): array
    {
        return self::neutralVars($neutral, $mode) + self::accentVars($accent, $mode, $neutral);
    }

    /** Override CSS for a validated pair, or '' when it is the default. */
    public static function css(string $accent, string $neutral): string
    {
        if ($accent === self::DEFAULT_ACCENT && $neutral === self::DEFAULT_NEUTRAL) {
            return '';
        }
        $light = self::tokens($accent, $neutral, 'light');
        $dark = self::tokens($accent, $neutral, 'dark');
        return ':root{' . self::declarations($light) . '}'
            . 'html[data-theme="dark"]{' . self::declarations($dark) . '}'
            . self::fixedCss($light, $dark);
    }

    /**
     * Both modes' values under names no colour mode re-maps (`--thallo-light-ink`,
     * `--thallo-dark-ink`, …): a white background keeps the light set in dark mode and a black one
     * the dark set in light mode (THEMING.md, "Fixed backgrounds"), so both must be readable at
     * once. Written whether colour mode is on or not: a black background needs the dark set either
     * way. Brand colours are not included: their background value is the same in both modes.
     *
     * @param array<string,string> $light
     * @param array<string,string> $dark
     */
    private static function fixedCss(array $light, array $dark): string
    {
        $fixed = [];
        $names = ['--bg', '--surface', '--surface-2', '--ink', '--muted', '--line', '--accent', '--accent-ink'];
        foreach (['light' => $light, 'dark' => $dark] as $mode => $vars) {
            foreach ($names as $var) {
                if (isset($vars[$var])) {
                    $fixed['--thallo-' . $mode . substr($var, 1)] = $vars[$var];
                }
            }
        }
        return ':root{' . self::declarations($fixed) . '}';
    }

    /**
     * The site's colour declarations including its palette (custom palette spec §3.2, §3.3). An
     * empty palette over a family neutral is exactly css(), so existing sites are byte-identical
     * (§7). Under Custom the light block carries the six custom values and the dark block the dark
     * base family's (slate when unset); each configured brand colour emits its fill and ink in both
     * modes, in the author's order, and a removed or never-issued id emits nothing. With colour mode
     * off no dark block is written.
     */
    public static function paletteCss(string $accent, string $neutral, Palette $palette, bool $colorMode): string
    {
        $custom = $neutral === 'custom' && $palette->customNeutral !== null;
        if (!$custom && $palette->configured() === []) {
            return self::css($accent, $neutral === 'custom' ? self::DEFAULT_NEUTRAL : $neutral);
        }
        $family = self::normalizeNeutral($neutral) ?? self::DEFAULT_NEUTRAL;
        $darkFamily = $custom ? ($palette->darkBase ?? self::DEFAULT_NEUTRAL) : $family;
        $light = ($custom ? self::customVars($palette->customNeutral ?? []) : self::neutralVars($family, 'light'))
            + self::accentVars($accent, 'light', $darkFamily);
        $dark = self::neutralVars($darkFamily, 'dark') + self::accentVars($accent, 'dark', $darkFamily);
        $ground = $dark['--bg'];
        // In the author's order; a removed or never-issued id emits nothing (§3.2).
        foreach ($palette->configured() as $slot => $brand) {
            [$fill, $ink] = self::brandVars($brand->hex, 'light', $ground);
            $light["--brand-{$slot}"] = $fill;
            $light["--brand-{$slot}-ink"] = $ink;
            // The background value: the hex as entered in every mode, so it is written once.
            $light["--brand-{$slot}-fill"] = $brand->hex;
            [$fill, $ink] = self::brandVars($brand->hex, 'dark', $ground);
            $dark["--brand-{$slot}"] = $fill;
            $dark["--brand-{$slot}-ink"] = $ink;
        }
        $css = ':root{' . self::declarations($light) . '}';
        return ($colorMode ? $css . 'html[data-theme="dark"]{' . self::declarations($dark) . '}' : $css)
            . self::fixedCss($light, $dark);
    }

    /**
     * A brand colour's text value and the black-or-white text colour for its background, for one
     * mode (custom palette spec §2.3). The text value is the hex as entered in light mode; in dark
     * mode it is mixed toward white in 5% steps until it reaches 4.5:1 against the dark ground, at
     * most 20 steps. A brand colour used as a background is the hex as entered in every mode
     * (`--brand-N-fill`), so the text colour is worked out against the hex, not the text value.
     *
     * @return array{0:string,1:string}
     */
    public static function brandVars(string $hex, string $mode, string $darkGround): array
    {
        $fill = $hex;
        if ($mode === 'dark') {
            for ($step = 1; $step <= 20 && self::contrast($fill, $darkGround) < 4.5; $step++) {
                $fill = self::mix($hex, '#ffffff', $step * 0.05);
            }
        }
        $ink = self::contrast($hex, '#000000') > self::contrast($hex, '#ffffff') ? '#000000' : '#ffffff';
        return [$fill, $ink];
    }

    /**
     * The palette's six custom values as the neutral variables they set.
     *
     * @param array<string,string> $six
     * @return array<string,string>
     */
    public static function customVars(array $six): array
    {
        $out = [];
        foreach (self::CUSTOM_VARS as $key => $var) {
            $out[$var] = $six[$key] ?? '';
        }
        return $out;
    }

    /**
     * Deterministic scope class for a scoped re-skin, or '' when neither resolves.
     * An unset/invalid dimension becomes the literal 'none' (style-block spec §4.1).
     */
    public static function skinClass(?string $accent, ?string $neutral): string
    {
        $a = self::normalizeAccent($accent ?? '');
        $n = self::normalizeNeutral($neutral ?? '');
        if ($a === null && $n === null) {
            return '';
        }
        return 'thallo-skin-' . ($a ?? 'none') . '-' . ($n ?? 'none');
    }

    /**
     * Scoped CSS re-skinning ONLY the set dimensions, following the global mode:
     *   .scope{ <light> } html[data-theme="dark"] .scope{ <dark> }
     * Returns '' when neither accent nor neutral resolves (style-block spec §4.1).
     */
    public static function scopedCss(?string $accent, ?string $neutral, string $scopeClass): string
    {
        $a = self::normalizeAccent($accent ?? '');
        $n = self::normalizeNeutral($neutral ?? '');
        if ($a === null && $n === null) {
            return '';
        }
        $vars = static function (string $mode) use ($a, $n): array {
            return ($n !== null ? self::neutralVars($n, $mode) : [])
                + ($a !== null ? self::accentVars($a, $mode) : []);
        };
        return '.' . $scopeClass . '{' . self::declarations($vars('light')) . '}'
            . 'html[data-theme="dark"] .' . $scopeClass . '{' . self::declarations($vars('dark')) . '}';
    }

    /**
     * The --accent / --accent-ink pair for one mode.
     *
     * @return array<string,string>
     */
    private static function accentVars(string $accent, string $mode, string $neutral = self::DEFAULT_NEUTRAL): array
    {
        if (isset(self::ACCENT[$accent])) {
            [$light, $dark] = self::ACCENT[$accent];
            return ['--accent' => $mode === 'dark' ? $dark : $light, '--accent-ink' => '#ffffff'];
        }
        // A brand colour. On a light ground it is used exactly as given — the brand is the brand.
        // On the dark ground it is lifted toward white until it can be seen there (the families
        // do the same with a lighter stop), keeping its hue. Either way the ink on it is whichever
        // of white and black is readable: between them, one always clears AA.
        $fill = $accent;
        if ($mode === 'dark') {
            $ground = self::neutralVars($neutral, 'dark')['--bg'];
            for ($step = 1; $step <= 20 && self::contrast($fill, $ground) < 4.5; $step++) {
                $fill = self::mix($accent, '#ffffff', $step * 0.05);
            }
        }
        $ink = self::contrast($fill, '#ffffff') >= self::contrast($fill, '#000000') ? '#ffffff' : '#000000';
        return ['--accent' => $fill, '--accent-ink' => $ink];
    }

    /** Relative luminance of a `#rrggbb` colour (WCAG 2). */
    private static function luminance(string $hex): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        return 0.2126 * $channel((int) $r) + 0.7152 * $channel((int) $g) + 0.0722 * $channel((int) $b);
    }

    /** `$from` moved `$amount` (0..1) of the way to `$to`, per channel. */
    private static function mix(string $from, string $to, float $amount): string
    {
        $a = sscanf($from, '#%02x%02x%02x');
        $b = sscanf($to, '#%02x%02x%02x');
        $out = '#';
        foreach ([0, 1, 2] as $i) {
            $out .= sprintf('%02x', (int) round((int) $a[$i] + ((int) $b[$i] - (int) $a[$i]) * $amount));
        }
        return $out;
    }

    /**
     * The six neutral vars for one mode.
     *
     * @return array<string,string>
     */
    /**
     * The neutral family's six tokens in one mode (design settings read the ground/surface).
     *
     * @return array<string,string>
     */
    public static function neutralTokens(string $neutral, string $mode): array
    {
        return self::neutralVars(self::normalizeNeutral($neutral) ?? self::DEFAULT_NEUTRAL, $mode);
    }

    private static function neutralVars(string $neutral, string $mode): array
    {
        return $mode === 'dark' ? self::NEUTRAL_DARK[$neutral] : self::NEUTRAL_LIGHT[$neutral];
    }

    /** @param array<string,string> $tokens */
    private static function declarations(array $tokens): string
    {
        $decls = '';
        foreach ($tokens as $name => $value) {
            $decls .= "{$name}:{$value};";
        }
        return $decls;
    }
}
