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

    /**
     * Every folder is a templates folder, the one names are relative to.
     *
     * @param string|null $themeDir null = the default theme itself
     * @param list<string> $contributedDirs in registry order
     * @param array<string,string> $overrides path => source
     */
    public function __construct(
        private readonly ?string $themeDir,
        private readonly array $contributedDirs,
        private readonly string $defaultDir,
        array $overrides = [],
    ) {
        // DatabaseTemplateLoader ignores an override of these two.
        $this->overrides = array_diff_key($overrides, TemplatePolicy::DISK_ONLY_TEMPLATES);
        $this->loaders = [
            'theme' => self::loader($themeDir === null ? [] : [$themeDir]),
            'package' => self::loader($contributedDirs),
            'default' => self::loader([$defaultDir]),
        ];
    }

    /** @return list<string> every template any layer holds, sorted */
    public function names(): array
    {
        $names = array_map('strval', array_keys($this->overrides));
        foreach ($this->loaders as $loader) {
            foreach ($loader->getPaths() as $dir) {
                $names = [...$names, ...self::templatesIn($dir)];
            }
        }
        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return array{source:string,layer:'override'|'theme'|'package'|'default'}|null */
    public function get(string $name): ?array
    {
        if (isset($this->overrides[$name])) {
            return ['source' => $this->overrides[$name], 'layer' => 'override'];
        }
        foreach ($this->loaders as $layer => $loader) {
            if ($loader->exists($name)) {
                return ['source' => $loader->getSourceContext($name)->getCode(), 'layer' => $layer];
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
        return new self($this->themeDir, $this->contributedDirs, $this->defaultDir, $overrides);
    }

    /** @param list<string> $dirs */
    private static function loader(array $dirs): FilesystemLoader
    {
        return new FilesystemLoader(array_values(array_filter($dirs, 'is_dir')));
    }

    /** @return list<string> */
    private static function templatesIn(string $dir): array
    {
        $names = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) {
                $names[] = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
            }
        }
        return $names;
    }
}
