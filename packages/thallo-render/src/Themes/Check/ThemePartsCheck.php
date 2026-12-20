<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Contracts\Capability\CapabilityRegistry;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRules;
use Thallo\Render\Themes\Parts\PartFile;
use Thallo\Render\Themes\Parts\PartLimits;

/** Checks that need the rest of the folder, or the site's installed packs. */
final class ThemePartsCheck
{
    /** The pictures a page may use, and what they are served as. */
    public const PICTURES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly ThemePartsReader $reader,
        private readonly BlockRegistry $registry,
        private readonly ?CapabilityRegistry $capabilities,
        private readonly array $allowedMimes = [],
        private readonly PartLimits $limits = new PartLimits(),
    ) {
    }

    /** A pack can supply a block even when the page does not mention it in needs. */
    public function cacheInputs(): array
    {
        return [
            $this->limits,
            $this->allowedMimes,
            array_column($this->capabilities?->all() ?? [], 'id'),
            array_column($this->capabilities?->enabled() ?? [], 'id'),
        ];
    }

    /** Hash the files a hand-copied theme can change in place, without parsing them on a hit. */
    public function digest(string $dir, CheckTime $time): string
    {
        $hash = hash_init('sha256');
        foreach ($this->limits->files as $folder => $max) {
            $root = $dir . '/' . $folder;
            $names = is_dir($root) && !is_link($root) ? @scandir($root) : false;
            hash_update($hash, serialize([$folder, file_exists($root), is_link($root), $names]));
            if ($names === false) {
                continue;
            }
            foreach ($names as $name) {
                $time->look();
                if (ThemeArchiveRules::passedOver($folder . '/' . $name)) {
                    continue;
                }
                if (--$max < 0) {
                    break; // An excess file already refuses this folder.
                }
                $path = $root . '/' . $name;
                $bytes = is_file($path) && !is_link($path)
                    ? @file_get_contents($path, false, null, 0, $this->limits->bytes + 1) : false;
                hash_update($hash, serialize($bytes));
            }
        }
        return hash_final($hash);
    }

    public function enabled(string $id): bool
    {
        return $this->capabilities?->isEnabled($id) ?? false;
    }

    /**
     * What a page needs, as the upload review names it: the extension's own name where this site has it, and
     * whether it is on here. A page that needs one that is off is kept, and appears when it is switched on.
     *
     * @param list<string> $ids
     * @return list<array{id:string,label:string,enabled:bool}>
     */
    public function named(array $ids): array
    {
        $labels = [];
        foreach ($this->capabilities?->all() ?? [] as $capability) {
            $labels[$capability->id] = $capability->label ?? $capability->id;
        }
        return array_map(fn (string $id): array => [
            'id' => $id, 'label' => $labels[$id] ?? $id, 'enabled' => $this->enabled($id),
        ], $ids);
    }

    /**
     * @param list<string> $templates
     * @return array{ThemeParts,list<ThemeProblem>,list<array{file:string,line:int,what:string}>,array<string,bool>}
     */
    public function inspect(string $dir, array $templates, ?CheckTime $time, ?string $theme = null): array
    {
        $parts = $this->reader->read($dir);
        $found = $scripts = $pictures = $needs = [];
        foreach ($parts->problems as $problem) {
            $found[] = new ThemeProblem($problem['file'], 1, $problem['message']);
        }
        $reserved = null;
        foreach ($templates as $path) {
            if (!preg_match('~^templates/blocks/([a-z][a-z0-9_-]*)\.twig$~D', $path, $match)) {
                continue;
            }
            $reserved ??= array_flip($this->registry->reservedSlugs($theme));
            if (!isset($parts->blocks[$match[1]]) && !isset($reserved[$match[1]])) {
                $found[] = new ThemeProblem($path, 1, 'draws a block this theme does not bring. '
                    . 'Another site has to make it by hand.', false);
            }
        }
        foreach ($parts->blocks as $slug => $block) {
            $time?->look();
            $file = "blocks/{$slug}.json";
            $view = "templates/blocks/{$slug}.twig";
            $reserved ??= array_flip($this->registry->reservedSlugs($theme));
            if (isset($reserved[$slug])) {
                $found[] = new ThemeProblem($file, 1, "The name {$slug} is reserved by Thallo or an installed pack.");
            } elseif (!preg_match('/^[a-z][a-z0-9]*[_-][a-z0-9]/', $slug)) {
                $found[] = new ThemeProblem($file, 1, 'Give the block a prefix, for example logright_till.', false);
            }
            if (!in_array($view, $templates, true)) {
                $found[] = new ThemeProblem($file, 1, "Add {$view} to this theme.");
            }
            $this->prepare($block->starterContent ?? [], $dir, $file, $pictures, $found, $scripts, $time);
        }

        $validate = $parts->pages === [] ? null : $this->registry->pageValidator($parts->blocks);
        $installed = array_column($this->capabilities?->all() ?? [], 'id');
        foreach ($parts->pages as $page) {
            $time?->look();
            $file = "pages/{$page->name}.json";
            if ($page->preview !== null) {
                $this->picture($page->preview, $dir, $file, $pictures, $found);
            }
            $missing = [];
            foreach ($page->needs as $id) {
                $needs[$id] ??= $this->enabled($id);
                if (!$needs[$id]) {
                    $missing[] = $id;
                }
            }
            if ($missing !== []) {
                $found[] = new ThemeProblem($file, 1, 'This page cannot be checked in full. It needs '
                    . implode(', ', $missing) . '.', false);
            }
            $items = $this->prepare($page->blocks, $dir, $file, $pictures, $found, $scripts, $time);
            try {
                $absent = array_diff($missing, $installed) !== [];
                foreach ($validate($items, $missing, $absent) as $path => $error) {
                    $found[] = new ThemeProblem($file, 1, "{$path} {$error}.");
                }
            } catch (\Throwable $e) {
                $found[] = new ThemeProblem($file, 1, 'This page could not be validated.');
            }
        }
        return [$parts, $found, $scripts, $needs];
    }

    /** Only the validation copy gets media ids. Keep checking nested blocks even if a pack is missing. */
    private function prepare(
        array $data,
        string $dir,
        string $file,
        array &$pictures,
        array &$found,
        array &$scripts,
        ?CheckTime $time,
    ): array|string {
        if (array_key_exists('theme_asset', $data)) {
            $time?->look();
            $path = $data['theme_asset'];
            $this->picture($path, $dir, $file, $pictures, $found);
            return substr(hash('sha256', is_string($path) ? $path : ''), 0, 12);
        }
        if (isset($data['data']) && in_array($data['type'] ?? null, ['html', 'shortcode'], true)) {
            $scripts[] = ['file' => $file, 'line' => 1, 'what' => $data['type'] === 'html'
                ? 'Raw HTML block' : 'Shortcode block'];
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->prepare($value, $dir, $file, $pictures, $found, $scripts, $time);
            }
        }
        return $data;
    }

    private function picture(mixed $path, string $dir, string $file, array &$pictures, array &$found): void
    {
        if (!PartFile::asset($path)) {
            $found[] = new ThemeProblem($file, 1, 'A theme_asset must name a picture in assets/.');
            return;
        }
        $asset = "assets/{$path}";
        if (!array_key_exists($path, $pictures)) {
            $root = realpath($dir . '/assets');
            $real = realpath($dir . '/' . $asset);
            $mime = self::PICTURES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
            $pictures[$path] = match (true) {
                !$root, !$real, is_link($dir . '/assets'), !str_starts_with($real, $root . '/'),
                !is_file($real), !is_readable($real) => "Cannot find {$asset} in this theme.",
                $mime === null, ($this->allowedMimes !== [] && !in_array($mime, $this->allowedMimes, true)),
                (@getimagesize($real)['mime'] ?? null) !== $mime
                    => "{$asset} is not a picture the media library takes.",
                default => null,
            };
        }
        if ($pictures[$path] !== null) {
            $found[] = new ThemeProblem($file, 1, $pictures[$path]);
        }
    }
}
