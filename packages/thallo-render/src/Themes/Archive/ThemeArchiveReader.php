<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Render\Themes\Store\ThemeFiles;

/**
 * Takes a theme out of a zip that a stranger may have made. Every name in it is checked before
 * anything is written, and one that is not allowed refuses the whole zip. What the zip says of itself
 * is not believed: bytes are counted as they are read, and each file must turn out to be what the zip
 * said. Only the contents are taken, never a right, an owner or a link.
 *
 * The theme may be in a folder of its own in the zip, whose name does not matter.
 */
final class ThemeArchiveReader
{
    private const CHUNK = 65536;

    private const KIND = 0170000;
    private const LINK = 0120000;
    private const FOLDER = 0040000;
    private const FILE = 0100000;

    public function __construct(
        private readonly int $maxZipBytes,
        private readonly int $maxUnpackedBytes,
        private readonly int $maxFiles,
    ) {
    }

    /**
     * @param string $into an empty folder, which is empty again when this throws
     * @return list<string> the templates in the zip that a site never takes from a theme, so that they
     *         were not written ({@see ThemeArchiveRules::diskOnly()})
     * @throws ThemeArchiveRefused
     * @throws \RuntimeException when the folder cannot be written
     */
    public function extract(string $zip, string $into): array
    {
        $into = rtrim($into, '/');
        if (!is_dir($into) || @scandir($into) !== ['.', '..']) {
            throw new \LogicException("{$into} is not an empty folder.");
        }
        $archive = $this->open($zip);
        try {
            $files = $this->files($archive);
            $diskOnly = array_filter($files, ThemeArchiveRules::diskOnly(...));
            $this->write($archive, array_diff_key($files, $diskOnly), $into);
            return array_values($diskOnly);
        } finally {
            $archive->close();
        }
    }

    private function open(string $zip): \ZipArchive
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ThemeArchiveRefused(
                "This server cannot read a zip, because PHP's zip extension is not installed.",
            );
        }
        if ((int) @filesize($zip) > $this->maxZipBytes) {
            throw new ThemeArchiveRefused(
                'The zip is too large. It may be ' . self::megabytes($this->maxZipBytes) . ' at most.',
            );
        }
        if (@file_get_contents($zip, length: 2) !== 'PK') {
            throw new ThemeArchiveRefused('This file is not a zip.');
        }
        $archive = new \ZipArchive();
        if (@$archive->open($zip, \ZipArchive::RDONLY) !== true) {
            throw new ThemeArchiveRefused('The zip is damaged or incomplete. Make it again, or download it again.');
        }
        return $archive;
    }

    /**
     * The theme's files, all of them allowed.
     *
     * @return array<int, string> index in the zip => path in the theme
     */
    private function files(\ZipArchive $archive): array
    {
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            // As it is written there. Windows puts backslashes between folders.
            $name = str_replace('\\', '/', (string) $archive->getNameIndex($i, \ZipArchive::FL_ENC_RAW));
            // Also what is passed over: a zip with such an entry was made to do harm.
            $refusal = ThemeArchiveRules::badPath(preg_replace('~(?<=[^/])/\z~', '', $name))
                ?? self::badEntry($archive, $i, $folder);
            if ($refusal !== null) {
                throw self::refused($name, $refusal);
            }
            // Folders are made for the files in them, so an entry of their own says nothing.
            if ($folder || str_ends_with($name, '/') || ThemeArchiveRules::passedOver($name)) {
                continue;
            }
            $names[$i] = $name;
            if (count($names) > $this->maxFiles) {
                throw new ThemeArchiveRefused(
                    "The zip holds more than {$this->maxFiles} files, the most a theme may have.",
                );
            }
        }
        $wrapper = self::wrapper($names);
        $files = [];
        foreach ($names as $i => $name) {
            $files[$i] = substr($name, strlen($wrapper));
            $refusal = ThemeArchiveRules::refusal($files[$i]);
            if ($refusal !== null) {
                throw self::refused($name, $refusal);
            }
        }
        self::refuseTwins($files);
        return $files;
    }

    /**
     * @param ?bool $folder set to whether the zip says it is a folder
     * @return ?string what is wrong with an entry, whatever its name
     */
    private static function badEntry(\ZipArchive $archive, int $i, ?bool &$folder): ?string
    {
        $about = $archive->statIndex($i);
        $attributes = 0;
        if ($about === false || !$archive->getExternalAttributesIndex($i, $system, $attributes)) {
            return 'is damaged. Make the zip again, or download it again.';
        }
        // Whatever system made the zip: some write a Unix mode and name another. Windows leaves it 0.
        $kind = ($attributes >> 16) & self::KIND;
        $folder = $kind === self::FOLDER;
        return match (true) {
            $kind === self::LINK
                => 'is a link to another file. A theme may not hold links: put the file itself there.',
            !in_array($kind, [0, self::FILE, self::FOLDER], true) => 'is neither a file nor a folder.',
            $about['encryption_method'] !== \ZipArchive::EM_NONE
                => 'is protected with a password. Make the zip again without one.',
            // The two that every zip tool writes; others depend on how PHP was built.
            !in_array($about['comp_method'], [\ZipArchive::CM_STORE, \ZipArchive::CM_DEFLATE], true)
                => 'is compressed in a way this site does not read. Make the zip again with the usual settings.',
            default => null,
        };
    }

    /**
     * The folder in the zip that the theme is in, with its slash; '' when it is in none.
     *
     * @param array<int, string> $names
     */
    private static function wrapper(array $names): string
    {
        if (in_array('theme.json', $names, true)) {
            return '';
        }
        $folder = strstr((string) reset($names), '/', true) . '/';
        $outside = array_filter($names, static fn (string $name): bool => !str_starts_with($name, $folder));
        if ($outside !== [] || !in_array($folder . 'theme.json', $names, true)) {
            throw new ThemeArchiveRefused('This is not a Thallo theme: it has no theme.json.');
        }
        return $folder;
    }

    /**
     * Two names that some disk would take for one, also as folders on the way to a file.
     *
     * @param array<int, string> $files
     */
    private static function refuseTwins(array $files): void
    {
        $seen = [];
        foreach ($files as $file) {
            $path = '';
            foreach (explode('/', $file) as $part) {
                $path = $path === '' ? $part : "{$path}/{$part}";
                $isFile = $path === $file;
                [$other, $otherIsFile] = $seen[strtolower($path)] ?? [$path, null];
                $seen[strtolower($path)] ??= [$path, $isFile];
                if ($other !== $path) {
                    throw new ThemeArchiveRefused(
                        "\"{$other}\" and \"{$path}\" differ only in capitals. Rename one of them.",
                    );
                }
                if ($isFile && $otherIsFile) {
                    throw self::refused($path, 'is in the zip twice.');
                }
                if ($otherIsFile !== null && $isFile !== $otherIsFile) {
                    throw self::refused($path, 'is both a file and a folder in the zip.');
                }
            }
        }
    }

    /** @param array<int, string> $files */
    private function write(\ZipArchive $archive, array $files, string $into): void
    {
        try {
            $left = $this->maxUnpackedBytes;
            foreach ($files as $i => $file) {
                self::makeFolders($into, dirname($file));
                $left -= $this->writeFile($archive, $i, $file, $into, $left);
            }
        } catch (\Throwable $e) {
            foreach (array_diff(@scandir($into) ?: [], ['.', '..']) as $entry) {
                try {
                    ThemeFiles::remove($into . '/' . $entry);
                } catch (\RuntimeException) {
                    // Why it stopped is what matters.
                }
            }
            throw $e;
        }
    }

    private static function makeFolders(string $into, string $folder): void
    {
        if ($folder === '.' || is_dir($into . '/' . $folder)) {
            return;
        }
        self::makeFolders($into, dirname($folder));
        // The server's umask may take rights away, so they are set again.
        if (!@mkdir($into . '/' . $folder, 0755) || !@chmod($into . '/' . $folder, 0755)) {
            throw new \RuntimeException("Cannot create {$into}/{$folder}.");
        }
    }

    /** @return int how many bytes it has */
    private function writeFile(\ZipArchive $archive, int $i, string $file, string $into, int $left): int
    {
        $damaged = self::refused($file, 'is damaged. Make the zip again, or download it again.');
        $about = $archive->statIndex($i);
        $in = @$archive->getStreamIndex($i);
        if ($about === false || $in === false) {
            throw $damaged;
        }
        // `x`: never through anything that is there already.
        $out = @fopen($into . '/' . $file, 'x');
        $bytes = 0;
        $checksum = hash_init('crc32b');
        $written = $out !== false && @chmod($into . '/' . $file, 0644);
        try {
            while ($written && !feof($in)) {
                $chunk = @fread($in, self::CHUNK);
                if ($chunk === false || $chunk === '') {
                    break; // whether that was all of it is checked below
                }
                $bytes += strlen($chunk);
                if ($bytes > $left) {
                    throw new ThemeArchiveRefused(
                        'The theme is too large. Its files may come to ' . self::megabytes($this->maxUnpackedBytes)
                        . ' at most, and "' . self::shown($file) . '" goes past that.',
                    );
                }
                hash_update($checksum, $chunk);
                $written = @fwrite($out, $chunk) === strlen($chunk);
            }
        } finally {
            fclose($in);
            $written = $out !== false && fclose($out) && $written;
        }
        if (!$written) {
            throw new \RuntimeException("Cannot write {$into}/{$file}.");
        }
        if ($bytes !== $about['size'] || hexdec(hash_final($checksum)) !== $about['crc']) {
            throw $damaged;
        }
        return $bytes;
    }

    private static function refused(string $name, string $why): ThemeArchiveRefused
    {
        return new ThemeArchiveRefused('"' . self::shown($name) . '" ' . $why);
    }

    /** A name nobody has checked, fit to be shown: its end says most. */
    private static function shown(string $name): string
    {
        $name = (string) preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', '?', mb_scrub($name, 'UTF-8'));
        return mb_strlen($name, 'UTF-8') > 100 ? '…' . mb_substr($name, -99, null, 'UTF-8') : $name;
    }

    private static function megabytes(int $bytes): string
    {
        return round($bytes / 1048576, 1) . ' MB';
    }
}
