<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Render\Themes\Parts\PartLimits;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;

/**
 * Takes a theme out of a zip that a stranger may have made. Every name in it is checked before
 * anything is written, and one that is not allowed refuses the whole zip. What the zip says of itself
 * is not believed: bytes are counted as they are read, and each file must turn out to be what the zip
 * said. Only the contents are taken, never a right, an owner or a link.
 *
 * The theme may be in a folder of its own in the zip, whose name does not matter. A zip with no templates is
 * a theme with none, such as one of CSS alone: a zip does not say that a folder is empty.
 */
final class ThemeArchiveReader
{
    private const CHUNK = 65536;
    private const DAMAGED = 'The zip is damaged or incomplete. Make it again, or download it again.';

    /** How far from the end of the file the zip's end may start: its longest comment, and its own size. */
    private const END = 65535 + 22 + 20;

    /**
     * An end for which the list is read: on disk 0, or after a pointer to its long form (zip64), when the
     * disk is not looked at. Anything else is a file that happens to hold these four bytes.
     */
    private const END_MARK = '/PK\x05\x06(?:(?=\0{4})|(?<=PK\x06\x07.{20}))/s';

    /** Room for the folders, and for the hidden file that macOS adds for each. */
    private const MOST_ENTRIES_PER_FILE = 10;

    /** An empty file, compressed, takes a few bytes. */
    private const NOTHING = 5;

    /** The site reads it whole, several times, and one of many MB takes more memory than PHP has. */
    private const LARGEST_MANIFEST = 1024 * 1024;

    private const KIND = 0170000;
    private const LINK = 0120000;
    private const FOLDER = 0040000;
    private const FILE = 0100000;

    public function __construct(
        private readonly int $maxZipBytes,
        private readonly int $maxUnpackedBytes,
        private readonly int $maxFiles,
        private readonly PartLimits $limits = new PartLimits(),
    ) {
    }

    /** The largest zip it takes, in bytes. */
    public function largestZip(): int
    {
        return $this->maxZipBytes;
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
        $this->refuseEndlessList($zip);
        $archive = new \ZipArchive();
        if (@$archive->open($zip, \ZipArchive::RDONLY) !== true) {
            throw new ThemeArchiveRefused(self::DAMAGED);
        }
        return $archive;
    }

    /**
     * Before the zip is opened, because opening it reads the whole list of what is in it, which a small
     * zip can make take minutes. What the zip says of the count is not believed: each entry of the list
     * starts with the same four bytes. A file's contents can hold those as well, so this may count too
     * many, never too few, as long as the list is read once. It is read again for each end that the zip
     * has, so there may be only one.
     */
    private function refuseEndlessList(string $zip): void
    {
        $in = @fopen($zip, 'r');
        $kept = $in === false ? '' : (string) @fread($in, 2);
        if ($in === false || $kept !== 'PK') {
            throw new ThemeArchiveRefused('This file is not a zip.');
        }
        $entries = 0;
        while (!feof($in) && ($chunk = @fread($in, self::CHUNK)) !== false) {
            $chunk = $kept . $chunk;
            $entries += substr_count($chunk, "PK\1\2");
            $kept = substr($chunk, -3);
        }
        $most = $this->maxFiles * self::MOST_ENTRIES_PER_FILE;
        if ($entries > $most) {
            throw new ThemeArchiveRefused(
                "The zip lists too many files and folders: more than {$most}, with the hidden ones. "
                . 'Leave out hidden folders such as .git, and make it again.',
            );
        }
        fseek($in, max(0, (int) filesize($zip) - self::END));
        if (preg_match_all(self::END_MARK, (string) stream_get_contents($in)) > 1) {
            throw new ThemeArchiveRefused(self::DAMAGED);
        }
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
            $name = self::nameOf($archive, $i);
            // Also what is passed over: a zip with such an entry was made to do harm.
            $refusal = ThemeArchiveRules::badPath(preg_replace('~(?<=[^/])/\z~', '', $name))
                ?? self::badEntry($archive, $i, str_ends_with($name, '/'));
            if ($refusal !== null) {
                throw self::refused($name, $refusal);
            }
            // Folders are made for the files in them, so an entry of their own says nothing.
            if (str_ends_with($name, '/') || ThemeArchiveRules::passedOver($name)) {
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
        $counts = array_fill_keys(array_keys($this->limits->files), 0);
        foreach ($names as $i => $name) {
            $files[$i] = substr($name, strlen($wrapper));
            $refusal = ThemeArchiveRules::refusal($files[$i]);
            if ($refusal !== null) {
                throw self::refused($name, $refusal);
            }
            $folder = dirname($files[$i]);
            if (isset($counts[$folder]) && ++$counts[$folder] > $this->limits->files[$folder]) {
                throw self::refused($name, "exceeds the limit of {$this->limits->files[$folder]} files in {$folder}/.");
            }
        }
        foreach (ThemeArchiveRules::clashes($files) as $i => $clash) {
            throw self::refused($names[$i], $clash);
        }
        return $files;
    }

    /** As it is written in the zip, but Windows puts backslashes between folders. */
    private static function nameOf(\ZipArchive $archive, int $i): string
    {
        return str_replace('\\', '/', (string) $archive->getNameIndex($i, \ZipArchive::FL_ENC_RAW));
    }

    /**
     * @param bool $folder whether it has a folder's name
     * @return ?string what is wrong with an entry, whatever its name
     */
    private static function badEntry(\ZipArchive $archive, int $i, bool $folder): ?string
    {
        $damaged = 'is damaged. Make the zip again, or download it again.';
        $about = $archive->statIndex($i);
        $attributes = 0;
        if ($about === false || !$archive->getExternalAttributesIndex($i, $system, $attributes)) {
            return $damaged;
        }
        // Whatever system made the zip: some write a Unix mode and name another. Windows leaves it 0.
        $kind = ($attributes >> 16) & self::KIND;
        return match (true) {
            $kind === self::LINK
                => 'is a link to another file. A theme may not hold links: put the file itself there.',
            !in_array($kind, [0, self::FILE, self::FOLDER], true) => 'is neither a file nor a folder.',
            $about['encryption_method'] !== \ZipArchive::EM_NONE
                => 'is protected with a password. Make the zip again without one.',
            // The two that every zip tool writes; others depend on how PHP was built.
            !in_array($about['comp_method'], [\ZipArchive::CM_STORE, \ZipArchive::CM_DEFLATE], true)
                => 'is compressed in a way this site does not read. Make the zip again with the usual settings.',
            // Either way something in the zip would be dropped without a word.
            !$folder && $kind === self::FOLDER,
            $folder && ($about['size'] !== 0 || $about['comp_size'] > self::NOTHING) => $damaged,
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
        if ($outside === [] && in_array($folder . 'theme.json', $names, true)) {
            return $folder;
        }
        // One in the theme's own folders is a file of the theme.
        $found = array_filter($names, static fn (string $name): bool => str_ends_with($name, '/theme.json')
            && preg_match('~(?:\A|/)(?:assets|templates|blocks|pages)/~', $name) !== 1);
        if ($found === []) {
            throw new ThemeArchiveRefused('This is not a Thallo theme: it has no theme.json.');
        }
        usort($found, static fn (string $a, string $b): int => substr_count($a, '/') <=> substr_count($b, '/'));
        throw new ThemeArchiveRefused(
            'The theme.json in this zip is in the folder "' . self::shown(dirname($found[0])) . '", with other '
            . 'things beside or around it. Make a zip of that folder alone, and upload that one.',
        );
    }

    /** @param array<int, string> $files */
    private function write(\ZipArchive $archive, array $files, string $into): void
    {
        try {
            $left = $this->maxUnpackedBytes;
            foreach ($files as $i => $file) {
                self::makeFolders($into, dirname($file));
                $bytes = $this->writeFile($archive, $i, $file, $into, $left);
                if ($file === 'theme.json' && $bytes > self::LARGEST_MANIFEST) {
                    throw new ThemeArchiveRefused('"theme.json" is too large. It may have 1 MB at most.');
                }
                $left -= $bytes;
            }
            self::makeFolders($into, 'templates');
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
        ThemeIncoming::makeFolder($into . '/' . $folder);
    }

    /** @return int how many bytes it has */
    private function writeFile(\ZipArchive $archive, int $i, string $file, string $into, int $left): int
    {
        $name = self::nameOf($archive, $i);
        $damaged = self::refused($name, 'is damaged. Make the zip again, or download it again.');
        $about = $archive->statIndex($i);
        $in = @$archive->getStreamIndex($i);
        if ($about === false || $in === false) {
            throw $damaged;
        }
        // `x`: never through anything that is there already.
        $out = @fopen($into . '/' . $file, 'x');
        $part = isset($this->limits->files[dirname($file)]);
        $bytes = 0;
        $checksum = hash_init('crc32b');
        $written = $out !== false && ThemeIncoming::close($into . '/' . $file);
        try {
            while ($written && !feof($in)) {
                $chunk = @fread($in, self::CHUNK);
                if ($chunk === false || $chunk === '') {
                    break; // whether that was all of it is checked below
                }
                $bytes += strlen($chunk);
                if ($part && $bytes > $this->limits->bytes) {
                    throw self::refused($name, $this->limits->tooLarge());
                }
                if ($bytes > $left) {
                    throw new ThemeArchiveRefused(
                        'The theme is too large. Its files may come to ' . self::megabytes($this->maxUnpackedBytes)
                        . ' at most, and "' . self::shown($name) . '" goes past that.',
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
    public static function shown(string $name): string
    {
        $name = (string) preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u', '?', mb_scrub($name, 'UTF-8'));
        return mb_strlen($name, 'UTF-8') > 100 ? '…' . mb_substr($name, -99, null, 'UTF-8') : $name;
    }

    private static function megabytes(int $bytes): string
    {
        return round($bytes / 1048576, 1) . ' MB';
    }
}
