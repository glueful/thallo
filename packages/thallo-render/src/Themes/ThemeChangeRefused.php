<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ThemeChangeBlocked;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRights;

/** A change to the themes was not made, and everything is as it was. The message is for the owner. */
final class ThemeChangeRefused extends ThemeChangeBlocked
{
    /** It is not as reviewed any more, or the review is no longer valid: look again. */
    public const CHANGED = 'changed';
    /** The name is. */
    public const TAKEN = 'taken';
    /** It would change what visitors see, and nobody said that it may. */
    public const LIVE = 'live';
    /** Visitors would lose content, and nobody confirmed the whole list of it. */
    public const WOULD_HIDE = 'would_hide';
    /** Somebody shows the theme that is to be deleted, or another theme has a part of itself in it. */
    public const IN_USE = 'in_use';
    /** The theme itself has some. */
    public const PROBLEMS = 'problems';
    /** It does not work with what was changed in the Theme editor where it would be live. */
    public const CONFLICT = 'conflict';
    /** The server's disk does not take it. */
    public const UNWRITABLE = 'unwritable';

    private const NOT_WRITTEN = 'The server could not write the theme to its disk. Nothing was changed. Something else '
        . 'may have changed the same files at that moment, so try again. If it happens again, the server\'s log says '
        . 'more.';
    private const FULL = 'The server could not write the theme to its disk, which is full or nearly full. Nothing was '
        . 'changed.';

    /** With less than this many bytes left, that is the likely reason. */
    private const NEARLY_FULL = 10 * 1024 * 1024;

    /**
     * @param self::* $reason
     * @param list<string> $list what to show with it: who uses the name or the theme, the problems, or the conflicts
     * @param ?ThemeReview $review the one that was to be confirmed, for {@see ThemeReviews::again()}, which
     *        is called once the lock on theme changes is released; null when there was none
     * @param ?ContentLoss $loss only with {@see WOULD_HIDE}: what was found so far. It names content, so whoever
     *        shows it asks first what may be read
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $list = [],
        public readonly ?ThemeReview $review = null,
        ?\Throwable $previous = null,
        public readonly ?ContentLoss $loss = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The disk did not take something. Often a folder belongs to another user of the server: the site and
     * the terminal may run as two. Then it says which folder, whose it is, and what to do from here.
     *
     * @param string $themesDir the site's themes folder
     * @param bool $isCommand whether a command in a terminal is told; otherwise the site is
     * @param ?string $name the theme that was to be installed; null when it was not about an installed one
     * @param ?string $otherwise the message where every folder can be written to
     */
    public static function unwritable(
        string $themesDir,
        \Throwable $why,
        bool $isCommand,
        ?string $name = null,
        ?ThemeReview $review = null,
        ?string $otherwise = null,
    ): self {
        $waiting = ' Or delete it: it only has what waits for a decision.';
        $installed = ' Everything in it has to stay: the installed themes are there.';
        $incoming = new ThemeIncoming($themesDir);
        $mine = '/' . basename($incoming->path());
        $folders = ['' => '', $mine => $waiting, "{$mine}/reviews" => $waiting]
            + ($name === null ? [] : ['/.installed' => $installed, "/.installed/{$name}" => $installed]);
        clearstatcache(true);
        $message = self::isFull($themesDir) ? self::FULL : $otherwise ?? self::NOT_WRITTEN;
        foreach ($folders as $folder => $more) {
            $path = rtrim($themesDir, '/') . $folder;
            $isThere = file_exists($path) || is_link($path);
            if ($isThere && $folder === $mine && !$incoming->isUsable()) {
                $message = self::aboutAnothers("themes{$folder}", $path, $isCommand);
                break;
            }
            if (self::isClosed($path)) {
                $message = self::aboutFolder("themes{$folder}", $path, $isCommand) . $more;
                break;
            }
        }
        return new self(self::UNWRITABLE, $message, [], $review, $why);
    }

    /**
     * A theme's folder that could not be deleted as a whole, said before anything is.
     *
     * @param array{string, 'closed'|'sticky'|'mount'} $why as {@see ThemeRights::whyNotRemovable()} has it
     */
    public static function notRemovable(string $themesDir, array $why, bool $isCommand, ThemeReview $review): self
    {
        [$path, $how] = $why;
        $name = 'themes' . substr($path, strlen(rtrim($themesDir, '/')));
        $who = $isCommand ? 'this command' : 'the site';
        $message = match ($how) {
            'closed' => self::aboutFolder($name, $path, $isCommand),
            'sticky' => "\"{$name}\" on the server belongs to the user \"" . self::userName((int) @lstat($path)['uid'])
                . "\", and the folder it is in lets nobody else delete it (it has the sticky bit). "
                . ucfirst($who) . ' runs as "' . self::userName(ThemeIncoming::user())
                . '", so nothing was changed. Let the same user have both.',
            'mount' => "\"{$name}\" on the server is a disk or a folder of its own that was mounted there, so it "
                . 'cannot be deleted and nothing was changed. Unmount it first.',
        };
        return new self(self::UNWRITABLE, ThemeText::plain($message), [], $review);
    }

    /**
     * Which folder the site could not write a theme to, if one was sent now, and what to do about it. It
     * makes nothing to find out, and what it cannot tell without doing so it passes over.
     *
     * @return ?string null: none that it knows of
     */
    public static function whyNotWritable(string $themesDir): ?string
    {
        $themesDir = rtrim($themesDir, '/');
        clearstatcache(true);
        if (!file_exists($themesDir) && !is_link($themesDir)) {
            return is_writable(dirname($themesDir))
                ? null
                : 'There is no folder "themes" on the server, and the site may not make it. Make it, and let the '
                    . 'user that the site runs as read, write and open it.';
        }
        $waiting = basename((new ThemeIncoming($themesDir))->likelyPath());
        foreach (['', "/{$waiting}", "/{$waiting}/reviews", '/.installed'] as $folder) {
            if (self::isClosed($themesDir . $folder)) {
                return self::aboutFolder("themes{$folder}", $themesDir . $folder, false, '. ');
            }
        }
        return null;
    }

    /** Whether something is there that is no folder this process can use. */
    private static function isClosed(string $path): bool
    {
        return (file_exists($path) || is_link($path))
            && !(is_dir($path) && is_readable($path) && is_writable($path) && is_executable($path));
    }

    /** Every name that this user's own folder for what waits could have is taken, and this is the first. */
    private static function aboutAnothers(string $name, string $path, bool $isCommand): string
    {
        $who = $isCommand ? 'this command' : 'the site';
        $what = match (true) {
            is_link($path) => ['is a link', 'the link'],
            !is_dir($path) => ['is a file', 'the file'],
            default => ['belongs to the user "' . self::userName((int) @fileowner($path)) . "\", and {$who} runs as \""
                . self::userName(ThemeIncoming::user()) . '"', 'the folder'],
        };
        return "\"{$name}\" on the server is where {$who} keeps what waits for a decision. It {$what[0]}, so it was "
            . "not used and nothing was changed. Every other name {$who} could take for it is taken as well. "
            . "Delete {$what[1]}, and what else has a name that starts the same, and try again.";
    }

    private static function isFull(string $themesDir): bool
    {
        // PHP says this of each write that failed, also of one whose warning was kept back.
        if (preg_match('/no space left|quota exceeded/i', error_get_last()['message'] ?? '') === 1) {
            return true;
        }
        $free = function_exists('disk_free_space') ? @disk_free_space($themesDir) : false;
        return $free !== false && $free < self::NEARLY_FULL;
    }

    private static function aboutFolder(
        string $folder,
        string $path,
        bool $isCommand,
        string $so = ', so nothing was changed. ',
    ): string {
        $me = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $owner = @fileowner($path);
        $who = $isCommand ? 'this command' : 'the site';
        $start = ucfirst($who) . " cannot write to the folder \"{$folder}\" on the server{$so}";
        if ($me === null || $owner === false) {
            return $start . 'It may belong to another user of the server than the one that '
                . "{$who} runs as. Let that one read, write and open it.";
        }
        [$mine, $theirs] = [self::userName($me), self::userName($owner)];
        if ($me === $owner) {
            return $start . "It belongs to \"{$mine}\", the user that {$who} runs as, who is not allowed to use it. "
                . 'Let that user read, write and open it. If it is allowed already, the disk is read-only.';
        }
        $start .= "It belongs to the user \"{$theirs}\", and {$who} runs as \"{$mine}\". ";
        if (!$isCommand) {
            return $start . "Give the folder, and everything in it, to \"{$mine}\".";
        }
        // It is the site's user who needs it most, and who that is cannot be seen from here.
        return $start . ($owner !== 0
            ? "Run the command as \"{$theirs}\"."
            : 'Give the folder, and everything in it, to the user that the site runs as, and run the command as '
                . 'that user.');
    }

    private static function userName(int $id): string
    {
        $about = function_exists('posix_getpwuid') ? posix_getpwuid($id) : false;
        return $about === false ? "number {$id}" : $about['name'];
    }
}
