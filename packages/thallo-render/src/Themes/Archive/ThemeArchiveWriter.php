<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\ThemeCard;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeText;

/**
 * Puts a theme in a zip, with the Theme editor's changes in it, so that another site can take it. A file that
 * an upload would refuse ({@see ThemeArchiveRules}) is left out, and said so. Whatever else another site
 * would refuse is said too, and the zip is made all the same: it is the owner's theme.
 *
 * The files are copied beside the zip first. ZipArchive reads them only when it is closed, so a zip of the
 * theme itself could have half a file that is being saved, or what a link put there meanwhile leads to.
 */
final class ThemeArchiveWriter
{
    /** How often a theme that is being changed is read. */
    private const TRIES = 3;

    /** Where the editor keeps the site's own CSS, among its changes to the theme. */
    private const CUSTOM_CSS = 'custom.css';

    /** The end of a zip with nothing in it, which ZipArchive does not make. */
    private const EMPTY_ZIP = "PK\5\6\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

    private const CHUNK = 65536;
    private const LONGEST_NAME = 100;

    private const KIND = 0170000;
    private const LINK = 0120000;
    private const FOLDER = 0040000;
    private const FILE = 0100000;

    /** @var (\Closure(string): void)|null */
    private readonly ?\Closure $step;

    /**
     * @param float $seconds how long the check may take
     * @param ?callable(string): void $step is told the name of each step when it is done, for tests
     */
    public function __construct(
        private readonly ThemeCheck $check,
        private readonly ThemeArchiveReader $reader,
        private readonly float $seconds = 20.0,
        ?callable $step = null,
    ) {
        $this->step = $step === null ? null : $step(...);
    }

    /**
     * @param array<string,string> $overrides template => its source in place of the file's, by its path in
     *        templates/, as {@see \Thallo\Render\Themes\ThemeUsage::overrideSources()} has them; none: the files
     *        as they are on disk
     * @param string $to where the zip goes, over what is there. Its folder needs room for the theme twice more
     *        meanwhile, under a name that starts with the zip's.
     * @return array{leftOut: list<string>, problems: list<ThemeProblem>} for the owner: each file that is not in
     *         the zip and why, but for hidden ones; and why a site would refuse it
     * @param ?ThemePartsWriter $parts blocks and pages made for the zip, which go into the copy, never the theme
     * @throws \RuntimeException when the theme is not there, or the disk does not take the zip; then what was at
     *         `$to` is as it was
     * @throws ThemePartsRefused where the parts cannot go into it
     */
    public function write(ResolvedTheme $theme, array $overrides, string $to, ?ThemePartsWriter $parts = null): array
    {
        ThemeChanges::takeTime();
        $work = $to . '.' . ThemeRecord::newId();
        ThemeIncoming::makeFolder($work);
        // Whoever resolved it has one too, until they ask for something else.
        $lease = $theme->version === null ? null : ThemeLease::hold($theme->dir);
        try {
            clearstatcache(true);
            // Where it leads now, to the end: a deploy may point the link to another folder meanwhile.
            $root = realpath($theme->dir);
            if ($root === false || !is_dir($root)) {
                throw new \RuntimeException("The theme \"{$theme->name}\" is not there.");
            }
            [$files, $leftOut, $isWhole] = $this->copy($root, $overrides, "{$work}/theme");
            // As the zip is unpacked: with no templates in it, it is a theme with none.
            is_dir("{$work}/theme/templates") || ThemeIncoming::makeFolder("{$work}/theme/templates");
            if ($parts !== null) {
                $made = $parts->into("{$work}/theme");
                $leftOut = array_diff_key($leftOut, array_flip($made));
                $files = array_values(array_unique([...$files, ...$made]));
                sort($files, SORT_STRING);
            }
            $this->zip("{$work}/theme", $files, "{$work}/zip");
            $this->step('zipped');
            $problems = $this->problems($theme->name, $work);
            if (!$isWhole) {
                array_unshift($problems, self::problem(
                    'was changed while the zip was made. Download it again, so that its files belong together.',
                ));
            }
            if (!@rename("{$work}/zip", $to)) {
                throw new \RuntimeException("Cannot write {$to}.");
            }
        } finally {
            $lease?->release();
            try {
                ThemeFiles::remove($work);
            } catch (\RuntimeException) {
                // Whether the zip was made is what matters.
            }
        }
        ksort($leftOut, SORT_STRING);
        $said = [];
        foreach ($leftOut as $path => $why) {
            $said[] = '"' . ThemeArchiveReader::shown((string) $path) . '" ' . $why;
        }
        return ['leftOut' => $said, 'problems' => $problems];
    }

    /** The largest zip a site takes, which is what another like this one takes too. */
    public function largestZip(): int
    {
        return $this->reader->largestZip();
    }

    /** What the download is called: `{name}-{version}.zip`, of letters, numbers, dots, dashes and underscores. */
    public function fileName(ResolvedTheme $theme): string
    {
        // RENDER_THEME may be a path.
        $name = self::plain(basename($theme->name));
        $version = self::plain((string) ThemeCard::fromDir($theme->name, $theme->dir)->toArray()['version']);
        return ($name === '' ? 'theme' : $name) . ($version === '' ? '' : "-{$version}") . '.zip';
    }

    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/[^A-Za-z0-9._-]+/', '', $text);
        return substr(ltrim($text, '.-'), 0, self::LONGEST_NAME);
    }

    /**
     * Everything that goes into the zip, read until it is the same twice.
     *
     * @param array<string,string> $overrides
     * @return array{list<string>, array<string,string>, bool} the files; those left out => why; whether they are
     *         the theme's as it was at one time
     */
    private function copy(string $root, array $overrides, string $into): array
    {
        for ($try = 1;; $try++) {
            $seen = self::look($root);
            $this->step('looked');
            [$files, $sources, $leftOut] = self::chosen($seen, $overrides);
            ThemeIncoming::makeFolder($into);
            $read = [];
            foreach ($files as $path) {
                if (!is_dir(dirname("{$into}/{$path}"))) {
                    @mkdir(dirname("{$into}/{$path}"), 0700, true);
                }
                if (!isset($sources[$path])) {
                    $read[$path] = self::read($root, $path, "{$into}/{$path}");
                } elseif (@file_put_contents("{$into}/{$path}", $sources[$path]) !== strlen($sources[$path])) {
                    throw new \RuntimeException("Cannot write {$into}/{$path}.");
                }
            }
            $this->step('copied');
            $isWhole = true;
            foreach ($read as $path => $contents) {
                $isSame = self::read($root, $path) === $contents;
                $isWhole = $isWhole && $isSame;
                if (!$isSame || $contents === null) {
                    @unlink("{$into}/{$path}");
                    $leftOut[$path] = $isSame ? 'cannot be read.' : 'was being changed while the zip was made.';
                }
            }
            $isWhole = $isWhole && self::look($root) === $seen;
            if ($isWhole || $try === self::TRIES) {
                return [array_values(array_diff($files, array_keys($leftOut))), $leftOut, $isWhole];
            }
            ThemeFiles::remove($into);
            usleep(200_000);
        }
    }

    /**
     * What the theme has now. No link is followed but the one to the theme itself.
     *
     * @return array{list<string>, array<string,string>} the files that a zip may have; the rest => why not
     */
    private static function look(string $root): array
    {
        clearstatcache(true);
        $files = $leftOut = [];
        $folders = [''];
        while ($folders !== []) {
            $folder = array_shift($folders);
            $entries = @scandir("{$root}/{$folder}");
            if ($entries === false) {
                if ($folder === '') {
                    throw new \RuntimeException("Cannot read {$root}.");
                }
                $leftOut[rtrim($folder, '/')] = 'cannot be read.';
                continue;
            }
            foreach ($entries as $entry) {
                $path = $folder . $entry;
                if (ThemeArchiveRules::passedOver($path)) {
                    continue; // the folder itself and the one above it too
                }
                $kind = (@lstat("{$root}/{$path}")['mode'] ?? 0) & self::KIND;
                // A folder that can have none of a theme's files is left out as one: it may have thousands.
                $isOpened = $kind === self::FOLDER && (ThemeArchiveRules::refusal("{$path}/a.js") === null
                    || ThemeArchiveRules::refusal("{$path}/a.twig") === null
                    || ThemeArchiveRules::refusal("{$path}/a.json") === null);
                $why = match ($kind) {
                    0 => 'cannot be read.',
                    self::LINK => 'is a link. A zip of a theme may not hold one: put what it leads to in its place.',
                    self::FOLDER => $isOpened ? null : ThemeArchiveRules::refusal("{$path}/a.js"),
                    self::FILE => self::refusal($path),
                    default => 'is neither a file nor a folder.',
                };
                if ($why !== null) {
                    $leftOut[$path] = $why;
                } elseif ($isOpened) {
                    $folders[] = "{$path}/";
                } else {
                    $files[] = $path;
                }
            }
        }
        return [$files, $leftOut];
    }

    private static function refusal(string $path): ?string
    {
        return ThemeArchiveRules::refusal($path) ?? (ThemeArchiveRules::diskOnly($path)
            ? 'is one that a site never takes from a theme: it uses its own.'
            : null);
    }

    /**
     * @param array{list<string>, array<string,string>} $seen
     * @param array<string,string> $overrides
     * @return array{list<string>, array<string,string>, array<string,string>} the files for the zip, in its order;
     *         the contents of those that were edited; those left out => why
     */
    private static function chosen(array $seen, array $overrides): array
    {
        [$files, $leftOut] = $seen;
        $sources = [];
        foreach ($overrides as $template => $source) {
            $path = $template === self::CUSTOM_CSS ? $template : "templates/{$template}";
            $why = $template === self::CUSTOM_CSS
                ? 'is your site\'s own CSS, which is not part of a theme.'
                : self::refusal($path);
            if ($why !== null) {
                $leftOut[$path] = $why;
                continue;
            }
            unset($leftOut[$path]); // it may be a link there
            $sources[$path] = $source;
        }
        // Of two that clash the first stays: the theme's own, and of those the one in small letters, as sites
        // ask for it.
        rsort($files, SORT_STRING);
        $files = array_values(array_unique([...$files, ...array_keys($sources)]));
        foreach (ThemeArchiveRules::clashes($files) as $i => $why) {
            $leftOut[$files[$i]] = $why;
            unset($files[$i]);
        }
        sort($files, SORT_STRING);
        return [$files, $sources, $leftOut];
    }

    /**
     * Reads a file of the theme, and only that: not what a link leads to that has taken its place, or that of a
     * folder it is in.
     *
     * @param ?string $to where to copy it
     * @return ?string what is in it, as a hash; null when it cannot be read
     * @throws \RuntimeException when the copy cannot be written
     */
    private static function read(string $root, string $path, ?string $to = null): ?string
    {
        $file = $root . DIRECTORY_SEPARATOR . strtr($path, '/', DIRECTORY_SEPARATOR);
        // `n`: where a pipe has taken its place, it does not wait for one to write to it.
        $in = @fopen($file, 'rn');
        if ($in === false) {
            return null;
        }
        $out = null;
        try {
            clearstatcache(true);
            $opened = fstat($in);
            $there = @lstat($file);
            $isIt = $opened !== false && $there !== false && ($opened['mode'] & self::KIND) === self::FILE
                && [$opened['dev'], $opened['ino']] === [$there['dev'], $there['ino']]
                && realpath($file) === $file;
            if (!$isIt) {
                return null;
            }
            $out = $to === null ? null : @fopen($to, 'x');
            $hash = hash_init('sha256');
            $bytes = 0;
            $isWritten = $out !== false;
            while ($isWritten && ($chunk = @fread($in, self::CHUNK)) !== false && $chunk !== '') {
                hash_update($hash, $chunk);
                $bytes += strlen($chunk);
                $isWritten = $out === null || @fwrite($out, $chunk) === strlen($chunk);
            }
            if (!$isWritten) {
                throw new \RuntimeException("Cannot write {$to}.");
            }
            return $bytes === (fstat($in)['size'] ?? null) ? hash_final($hash) : null;
        } finally {
            fclose($in);
            is_resource($out) && fclose($out);
        }
    }

    /** @param list<string> $files */
    private function zip(string $from, array $files, string $to): void
    {
        if ($files === []) {
            $isMade = @file_put_contents($to, self::EMPTY_ZIP) === strlen(self::EMPTY_ZIP);
        } else {
            if (!class_exists(\ZipArchive::class)) {
                throw new \RuntimeException("PHP's zip extension is not installed.");
            }
            $zip = new \ZipArchive();
            $isMade = @$zip->open($to, \ZipArchive::CREATE | \ZipArchive::EXCL) === true;
            // The same for every file and whoever downloads it, so that the same theme makes the same zip.
            $date = (int) mktime(0, 0, 0, 1, 1, 1980);
            foreach ($isMade ? $files : [] as $file) {
                $isMade = $isMade && @$zip->addFile("{$from}/{$file}", $file) && $zip->setMtimeName($file, $date)
                    && $zip->setExternalAttributesName($file, \ZipArchive::OPSYS_UNIX, (self::FILE | 0644) << 16);
            }
            $isMade = @$zip->close() && $isMade;
        }
        // What was changed in the editor is not for others on the server.
        if (!$isMade || !ThemeIncoming::close($to)) {
            throw new \RuntimeException("Cannot write {$to}.");
        }
    }

    /** @return list<ThemeProblem> what a site like this one would refuse */
    private function problems(string $name, string $work): array
    {
        $problems = [];
        ThemeIncoming::makeFolder("{$work}/unpacked");
        try {
            $this->reader->extract("{$work}/zip", "{$work}/unpacked");
        } catch (ThemeArchiveRefused $e) {
            $problems[] = self::problem($e->getMessage());
        }
        $found = $this->check->check("{$work}/theme", $name, new CheckTime($this->seconds))->problems;
        foreach ($found as $problem) {
            $message = ThemeText::plain($problem->message, ["{$work}/theme"]);
            $problems[] = new ThemeProblem($problem->file, $problem->line, $message);
        }
        return $problems;
    }

    private static function problem(string $message): ThemeProblem
    {
        return new ThemeProblem('theme', 1, $message);
    }

    private function step(string $done): void
    {
        $this->step === null ?: ($this->step)($done);
    }
}
