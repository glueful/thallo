<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Render\Themes\Store\ThemeIncoming;

/**
 * Puts the blocks and pages made of a workspace's content into the copy of a theme that goes into a zip, never
 * into the theme itself. Then, as the last thing before the zip is closed, it searches every file made for it,
 * and the template of each block that goes, for the workspace's ids: one that is found stops the zip.
 *
 * It also says what each file of the zip is, by its sha256, so that the zip can be compared with its review.
 */
final class ThemePartsWriter
{
    /** @var array<string,string> path => sha256, of every file of the copy once the parts are in it */
    private array $digests = [];
    /** @var list<string> */
    private array $replaced = [];

    /**
     * @param array<string,string> $files path in the theme => what is in it: `pages/…`, `blocks/…`
     * @param array<string,array{uuid: string, size: int, sha256: string, bytes: \Closure(): ?string}> $pictures
     *        path in the theme => the picture, which must still be what was read
     * @param \Closure(string): list<array{kind: string, id: string, at: string}> $ids the workspace's ids a file
     *        holds
     * @param list<string> $templates the templates that go with the blocks, by their path in the theme
     */
    public function __construct(
        private readonly array $files,
        private readonly array $pictures,
        private readonly \Closure $ids,
        private readonly array $templates = [],
    ) {
    }

    /**
     * @param string $folder the copy of the theme
     * @return list<string> the paths it wrote, sorted
     * @throws ThemePartsRefused where a file holds an id of the workspace, or a picture is not what was read
     * @throws \RuntimeException where the copy cannot be written
     */
    public function into(string $folder): array
    {
        $changed = [];
        $written = [];
        foreach ($this->pictures as $path => $picture) {
            $bytes = ($picture['bytes'])();
            if ($bytes === null || hash('sha256', $bytes) !== $picture['sha256']) {
                $changed[] = "picture {$picture['uuid']}";
                continue;
            }
            self::put($folder, $path, $bytes);
            $written[] = $path;
        }
        if ($changed !== []) {
            throw ThemePartsRefused::changed($changed);
        }
        foreach ($this->files as $path => $contents) {
            !is_file("{$folder}/{$path}") ?: $this->replaced[] = $path;
            self::put($folder, $path, $contents);
            $written[] = $path;
        }
        $missing = array_values(array_filter($this->templates, static fn (string $path): bool
            => !is_file("{$folder}/{$path}")));
        $missing === [] ?: throw ThemePartsRefused::missing($missing);
        $found = [];
        foreach ([...array_keys($this->files), ...$this->templates] as $path) {
            // Not looked at is not "none found".
            $contents = @file_get_contents("{$folder}/{$path}");
            $contents !== false ?: throw new \RuntimeException("Cannot read {$folder}/{$path} to look for ids.");
            foreach (($this->ids)($contents) as $id) {
                $found[] = "{$path}, {$id['at']}: an id of this site ({$id['kind']})";
            }
        }
        if ($found !== []) {
            throw ThemePartsRefused::holdsIds($found);
        }
        $this->digests = self::fingerprints($folder);
        sort($written, SORT_STRING);
        return $written;
    }

    /** @return list<string> the theme's own files that a file made here took the place of */
    public function replaced(): array
    {
        return $this->replaced;
    }

    /** @return array<string,string> path => sha256 of each file of the copy, as it went into the zip */
    public function digests(): array
    {
        return $this->digests;
    }

    private static function put(string $folder, string $path, string $contents): void
    {
        // Inside the copy, always.
        $place = '#\A(?:pages|blocks|assets)/(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*[A-Za-z0-9_-][A-Za-z0-9._-]*\z#';
        if (preg_match($place, $path) !== 1 || str_contains($path, '..')) {
            throw new \RuntimeException("{$path} is no place in a theme.");
        }
        $to = "{$folder}/{$path}";
        $at = $folder;
        foreach (array_slice(explode('/', $path), 0, -1) as $part) {
            $at .= "/{$part}";
            is_dir($at) || ThemeIncoming::makeFolder($at);
        }
        if (@file_put_contents($to, $contents) !== strlen($contents)) {
            throw new \RuntimeException("Cannot write {$to}.");
        }
    }

    /** @return array<string,string> */
    private static function fingerprints(string $folder): array
    {
        $digests = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $path = substr((string) $file->getPathname(), strlen($folder) + 1);
                $digests[strtr($path, DIRECTORY_SEPARATOR, '/')] = (string) hash_file('sha256', (string) $file);
            }
        }
        ksort($digests, SORT_STRING);
        return $digests;
    }
}
