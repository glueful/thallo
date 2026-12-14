<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\TemplatePolicy;
use Twig\Loader\FilesystemLoader;

/**
 * Which source a template name means, in the order the site looks: a workspace's overrides, the
 * theme, the active packs, the default theme. Folders are read with the loader the site uses, so a
 * name is understood the same way here (`./a.twig`, a file that is not a .twig).
 */
final class TemplateLayers
{
    /** @var array<string,string> */
    private readonly array $overrides;

    /** @var array<'theme'|'package'|'default', FilesystemLoader> */
    private readonly array $loaders;

    /** @var list<array{string, FilesystemLoader}> the packs that are switched off */
    private readonly array $switchedOffLoaders;

    /**
     * Every folder is a templates folder, the one names are relative to.
     *
     * @param string|null $themeDir null = the default theme itself
     * @param list<string> $contributedDirs in registry order
     * @param array<string,string> $overrides path => source
     * @param array<string,string> $switchedOff folder => the pack it belongs to. No layer: the site does
     *        not look there.
     */
    public function __construct(
        private readonly ?string $themeDir,
        private readonly array $contributedDirs,
        private readonly string $defaultDir,
        array $overrides = [],
        private readonly array $switchedOff = [],
    ) {
        // DatabaseTemplateLoader ignores an override of these two.
        $this->overrides = array_diff_key($overrides, TemplatePolicy::DISK_ONLY_TEMPLATES);
        $this->loaders = [
            'theme' => self::loader($themeDir === null ? [] : [$themeDir]),
            'package' => self::loader($contributedDirs),
            'default' => self::loader([$defaultDir]),
        ];
        $this->switchedOffLoaders = array_map(
            static fn (string $dir, string $pack): array => [$pack, self::loader([$dir])],
            array_keys($switchedOff),
            $switchedOff,
        );
    }

    /** @return list<string> every template any layer holds, sorted */
    public function names(): array
    {
        $names = array_map('strval', array_keys($this->overrides));
        foreach ($this->entries() as $name => $entry) {
            if ($entry->isFile() && str_ends_with($name, '.twig')) {
                $names[] = self::asFound($name);
            }
        }
        return self::sorted($names);
    }

    /**
     * Whatever is right in one folder of the files, also where that folder is a link, which names() does not
     * follow. What of it is a template, {@see exists()} says.
     *
     * @return list<string> names as a template would have them
     */
    public function namesIn(string $folder): array
    {
        $names = [];
        foreach ($this->loaders as $loader) {
            foreach ($loader->getPaths() as $dir) {
                foreach (@scandir("{$dir}/{$folder}") ?: [] as $entry) {
                    $names[] = "{$folder}/{$entry}";
                }
            }
        }
        return self::sorted($names);
    }

    /** @return list<string> every templates folder, or one below it, that cannot be read, sorted */
    public function unreadableFolders(): array
    {
        $names = [];
        foreach ($this->entries() as $name => $entry) {
            if ($entry->isDir() && !($entry->isReadable() && $entry->isExecutable())) {
                $names[] = $name;
            }
        }
        return self::sorted($names);
    }

    /** Whether any layer has it, readable or not. */
    public function exists(string $name): bool
    {
        return isset($this->overrides[$name]) || $this->layerOf($name) !== null;
    }

    public function hasSwitchedOffPacks(): bool
    {
        return $this->switchedOff !== [];
    }

    /**
     * Whether the site may draw it by its name, and not only where another template asks for it. Such
     * names are in a folder (`entry/post.twig`, `shop/cart.twig`, `blocks/hero.twig`), or the packs or
     * the default theme have them too, for else the page would fail under a theme that has not.
     */
    public function mayBeDrawn(string $name): bool
    {
        $path = self::path($name);
        if (str_contains($path, '/')) {
            return !str_starts_with($path, 'partials/');
        }
        return $path !== 'layout.twig'
            && ($this->loaders['package']->exists($path) || $this->loaders['default']->exists($path));
    }

    /** The pack that would supply it if it were on; null when none would. */
    public function switchedOffPackWith(string $name): ?string
    {
        foreach ($this->switchedOffLoaders as [$pack, $loader]) {
            if ($loader->exists($name)) {
                return $pack;
            }
        }
        return null;
    }

    /**
     * The one name a template goes by, so `./a.twig` and `sub/../a.twig` are `a.twig`. An override
     * is found only by its exact name, so any other spelling of it means the file below, which
     * goes by `./a.twig`. So does a file whose name starts with `@` ({@see asFound()}).
     */
    public function canonical(string $name): string
    {
        if (isset($this->overrides[$name])) {
            return $name;
        }
        $path = self::path($name);
        return isset($this->overrides[$path]) ? './' . $path : self::asFound($path);
    }

    /** The name the loader finds a file by: it takes `@` at the start of one for a namespace. */
    private static function asFound(string $path): string
    {
        return str_starts_with($path, '@') ? './' . $path : $path;
    }

    /**
     * Null when no layer has it, or the one that does cannot read it.
     *
     * @return array{source:string,layer:'override'|'theme'|'package'|'default'}|null
     */
    public function get(string $name): ?array
    {
        if (isset($this->overrides[$name])) {
            return ['source' => $this->overrides[$name], 'layer' => 'override'];
        }
        $layer = $this->layerOf($name);
        if ($layer === null) {
            return null;
        }
        foreach ($this->loaders[$layer]->getPaths() as $dir) {
            $file = $dir . '/' . self::path($name);
            if (is_file($file)) {
                return is_readable($file)
                    ? ['source' => (string) file_get_contents($file), 'layer' => $layer]
                    : null;
            }
        }
        return null;
    }

    /**
     * The same folders under these overrides, in place of any it had.
     *
     * @param array<string,string> $overrides path => source
     */
    public function withOverrides(array $overrides): self
    {
        return new self($this->themeDir, $this->contributedDirs, $this->defaultDir, $overrides, $this->switchedOff);
    }

    /** @param list<string> $dirs */
    private static function loader(array $dirs): FilesystemLoader
    {
        return new FilesystemLoader(array_values(array_filter($dirs, 'is_dir')));
    }

    /** @return 'theme'|'package'|'default'|null */
    private function layerOf(string $name): ?string
    {
        foreach ($this->loaders as $layer => $loader) {
            if ($loader->exists($name)) {
                return $layer;
            }
        }
        return null;
    }

    /** A name as FilesystemLoader tidies it. */
    private static function path(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $main = '@' . FilesystemLoader::MAIN_NAMESPACE . '/';
        $parts = [];
        foreach (explode('/', str_starts_with($name, $main) ? substr($name, strlen($main)) : $name) as $part) {
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }
        return implode('/', $parts);
    }

    /** @return iterable<string, \SplFileInfo> what every folder holds, by its path there */
    private function entries(): iterable
    {
        foreach ($this->loaders as $loader) {
            foreach ($loader->getPaths() as $dir) {
                if (!is_readable($dir) || !is_executable($dir)) {
                    yield '.' => new \SplFileInfo($dir);
                    continue;
                }
                $entries = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::SELF_FIRST,
                    \RecursiveIteratorIterator::CATCH_GET_CHILD,
                );
                foreach ($entries as $entry) {
                    yield ltrim(str_replace('\\', '/', substr($entry->getPathname(), strlen($dir))), '/') => $entry;
                }
            }
        }
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);
        return $names;
    }
}
