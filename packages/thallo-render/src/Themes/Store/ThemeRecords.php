<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Thallo\Render\ThemeConfigError;

/**
 * The records on disk, themes/.installed/{name}.json. Each is replaced by one rename, so a reader
 * sees the old record or the new one. A record that is there and cannot be used is an error, never
 * "no record": that would serve a hand-copied folder the record had hidden.
 */
final class ThemeRecords
{
    private readonly string $dir;

    public function __construct(string $themesDir)
    {
        $this->dir = rtrim($themesDir, '/') . '/.installed';
    }

    /**
     * @param string $name in any case
     * @return ?ThemeRecord null when the theme has none
     * @throws ThemeConfigError when it has one that cannot be read or is not a record
     */
    public function read(string $name): ?ThemeRecord
    {
        $name = strtolower($name);
        if (!ThemeRecord::isName($name)) {
            return null;
        }
        $file = $this->file($name);
        $json = $this->contents($file);
        if ($json === null) {
            return null;
        }
        try {
            $record = ThemeRecord::fromArray(json_decode($json, true, 8, JSON_THROW_ON_ERROR));
        } catch (\JsonException | \InvalidArgumentException $e) {
            throw new ThemeConfigError("The theme record {$file} is broken: {$e->getMessage()}.", 0, $e);
        }
        if ($record->name !== $name) {
            throw new ThemeConfigError("The theme record {$file} is broken: it is the record of '{$record->name}'.");
        }
        return $record;
    }

    /** Where an installed version is kept, whether or not it is there. */
    public function versionDir(string $name, string $version): string
    {
        $name = strtolower($name);
        if (!ThemeRecord::isName($name) || !ThemeRecord::isId($version)) {
            throw new \InvalidArgumentException("'{$name}' and '{$version}' do not name an installed version.");
        }
        return "{$this->dir}/{$name}/{$version}";
    }

    /** Puts the record in place of the old one, whole or not at all. */
    public function write(ThemeRecord $r): void
    {
        $this->put($r->name, $r->toArray());
    }

    public function note(WaitingVersion $waiting): WaitingVersion
    {
        if ($this->waiting($waiting->theme) !== null) {
            throw new \LogicException('Settle the previous change of this theme first.');
        }
        $waiting = $waiting->basedOn($this->read($waiting->theme));
        $this->put($waiting->theme . '.waiting', (array) $waiting);
        return $waiting;
    }

    public function waiting(string $name): ?WaitingVersion
    {
        $name = strtolower($name);
        if (!ThemeRecord::isName($name)) {
            return null;
        }
        $file = $this->file($name . '.waiting');
        $json = $this->contents($file);
        if ($json === null) {
            return null;
        }
        try {
            $note = new WaitingVersion(...json_decode($json, true, 4, JSON_THROW_ON_ERROR));
            if ($note->theme !== $name) {
                throw new \InvalidArgumentException('The name does not match.');
            }
            return $note;
        } catch (\Throwable $e) {
            throw new ThemeConfigError("The waiting theme version in {$file} cannot be read.", 0, $e);
        }
    }

    public function removeNote(string $name): void
    {
        if (!ThemeRecord::isName($name)) {
            throw new \InvalidArgumentException('Invalid theme name.');
        }
        $this->unlinkFile($name . '.waiting');
    }

    private function put(string $name, array $data): void
    {
        $file = $this->file($name);
        $this->makeFolder();
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $json = json_encode($data, $flags) . "\n";
        // Beside the record, since a rename is only one step within a filesystem. The leading dot
        // keeps one left by a killed process from being taken for a record.
        $tmp = "{$this->dir}/.{$name}.json.tmp-" . getmypid() . '-' . bin2hex(random_bytes(3));
        $handle = @fopen($tmp, 'x');
        if ($handle === false) {
            throw new \RuntimeException("Cannot write {$file}: its folder is not writable.");
        }
        $written = @fwrite($handle, $json) === strlen($json) && fflush($handle) && @fsync($handle);
        // Closed whatever happened before it, and 0644 under any umask: the web user and the
        // terminal user both read it.
        $written = fclose($handle) && $written && ThemeRights::give($tmp, 0644);
        ThemeRights::handOver($tmp, dirname($this->dir));
        if (!$written || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot write {$file}.");
        }
    }

    /**
     * The folder for the records and the versions, where it is not there yet.
     *
     * @throws \RuntimeException
     */
    public function makeFolder(): void
    {
        $themesDir = dirname($this->dir);
        if (!is_dir($themesDir)) {
            // 0755 for every folder this makes, from its first moment: the web user opens them on every
            // request, whatever the umask of the terminal user who writes the first record.
            $umask = umask(0022);
            @mkdir($themesDir, 0755, true);
            umask($umask);
        }
        ThemeRights::haveFolderOfTheSite($this->dir, $themesDir);
    }

    public function remove(string $name): void
    {
        $name = strtolower($name);
        if (!ThemeRecord::isName($name)) {
            throw new \InvalidArgumentException("'{$name}' is not the name of a theme record.");
        }
        $this->unlinkFile($name);
    }

    private function unlinkFile(string $name): void
    {
        $file = $this->file($name);
        if (!@unlink($file) && $this->isThere($file)) {
            throw new \RuntimeException("Cannot remove {$file}.");
        }
    }

    /** @return list<string> every theme with a record, a deleted or broken one included */
    public function names(): array
    {
        return $this->listed('.json');
    }

    /** @return list<string> */
    public function waitingNames(): array
    {
        return $this->listed('.waiting.json');
    }

    private function listed(string $suffix): array
    {
        if (!$this->hasFolder()) {
            return [];
        }
        $entries = @scandir($this->dir);
        if ($entries === false) {
            throw $this->unusable();
        }
        $names = [];
        foreach ($entries as $entry) {
            $name = basename($entry, $suffix);
            if ($name !== $entry && ThemeRecord::isName($name)) {
                $names[] = $name;
            }
        }
        return $names;
    }

    private function file(string $name): string
    {
        return "{$this->dir}/{$name}.json";
    }

    /** Null when there is no such file. */
    private function contents(string $file): ?string
    {
        // Again when it could not be read: it may have been removed, and put back, since it was seen.
        for ($try = 0; $try < 3; $try++) {
            if (!$this->isThere($file)) {
                return null;
            }
            $contents = @file_get_contents($file);
            if ($contents !== false) {
                return $contents;
            }
        }
        throw new ThemeConfigError("The theme record {$file} cannot be read.");
    }

    private function isThere(string $file): bool
    {
        clearstatcache(true, $file);
        return $this->hasFolder() && (file_exists($file) || is_link($file));
    }

    /**
     * False only when there is no .installed at all. One that is there and cannot be used, such as a
     * link to storage that is not mounted, would otherwise read as "no records".
     */
    private function hasFolder(): bool
    {
        clearstatcache(true, $this->dir);
        if (!file_exists($this->dir) && !is_link($this->dir)) {
            return false;
        }
        if (!is_dir($this->dir) || !is_executable($this->dir) || !is_readable($this->dir)) {
            throw $this->unusable();
        }
        return true;
    }

    private function unusable(): ThemeConfigError
    {
        return new ThemeConfigError(
            "The theme records in {$this->dir} cannot be read: it is not a folder Thallo can open.",
        );
    }
}
