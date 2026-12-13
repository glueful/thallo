<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/** A change to the themes was not made, and everything is as it was. The message is for the owner. */
final class ThemeChangeRefused extends \RuntimeException
{
    /** It is not as reviewed any more, or the review is no longer valid: look again. */
    public const CHANGED = 'changed';
    /** The name is. */
    public const TAKEN = 'taken';
    /** It would change what visitors see, and nobody said that it may. */
    public const LIVE = 'live';
    /** The theme itself has some. */
    public const PROBLEMS = 'problems';
    /** It does not work with what was changed in the Theme editor where it would be live. */
    public const CONFLICT = 'conflict';
    /** The server's disk does not take it. */
    public const UNWRITABLE = 'unwritable';

    private const NOT_WRITTEN = 'The server could not write the theme to its disk, which may be full. Nothing was '
        . 'changed.';

    /**
     * @param self::* $reason
     * @param list<string> $list what to show with it: who uses the name, the problems, or the conflicts
     * @param ?ThemeReview $review the one that was to be confirmed, for {@see ThemeReviews::again()}, which
     *        is called once the lock on theme changes is released; null when there was none
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $list = [],
        public readonly ?ThemeReview $review = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The disk did not take something. Often a folder belongs to another user of the server, because a
     * command was run as that user first: then it says which folder, and what to do.
     *
     * @param string $themesDir the site's themes folder
     * @param ?string $name the theme that was to be installed; null when it was not about an installed one
     * @param string $otherwise the message where every folder can be written to
     */
    public static function unwritable(
        string $themesDir,
        \Throwable $why,
        ?string $name = null,
        ?ThemeReview $review = null,
        string $otherwise = self::NOT_WRITTEN,
    ): self {
        $keeps = 'Everything in it has to stay: the installed themes are there.';
        $folders = ['' => '', '/.incoming' => 'Or delete it: it only has what waits for a decision.']
            + ['/.incoming/reviews' => 'Or delete it: it only has what waits for a decision.']
            + ($name === null ? [] : ['/.installed' => $keeps, "/.installed/{$name}" => $keeps]);
        clearstatcache(true);
        $message = $otherwise;
        foreach ($folders as $folder => $more) {
            $path = rtrim($themesDir, '/') . $folder;
            $isThere = file_exists($path) || is_link($path);
            if ($isThere && !(is_dir($path) && is_readable($path) && is_writable($path) && is_executable($path))) {
                $message = trim("The site cannot write to the folder \"themes{$folder}\" on the server, so nothing "
                    . 'was changed. It may belong to another user of the server, because a command was run as that '
                    . 'user. Give the folder, and everything in it, to the user that the site runs as. ' . $more);
                break;
            }
        }
        return new self(self::UNWRITABLE, $message, [], $review, $why);
    }
}
