<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

use Glueful\Http\Response;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;

/**
 * What the admin API answers when a theme was not uploaded, reviewed or changed: always the same four things
 * under `error.details`, and never a place on the server's disk.
 */
final class ThemeRefusals
{
    public function __construct(
        private readonly ThemeReviews $reviews,
        private readonly string $themesDir,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** @throws \Throwable what is no refusal, as it is */
    public function answer(\Throwable $e): Response
    {
        return match (true) {
            $e instanceof ThemeChangeRefused => $e->reason === ThemeChangeRefused::CHANGED
                ? self::say(409, $e->reason, $e->getMessage(), $e->list, $this->newReview($e->review))
                : self::say(422, $e->reason, $e->getMessage(), $e->list),
            $e instanceof ThemeUploadRefused => self::say($e->status, $e->reason, $e->getMessage()),
            $e instanceof ThemeArchiveRefused,
            $e instanceof \InvalidArgumentException => self::say(422, 'invalid', $e->getMessage()),
            $e instanceof ThemeChangeBusy => self::say(409, 'busy', $e->getMessage()),
            $e instanceof ThemeChangeLockLost,
            $e instanceof ThemeChangeLockUnavailable => $this->logged($e, 503, 'lock', $e->getMessage()),
            $e instanceof ThemeConfigError => $this->logged(
                $e,
                500,
                'server',
                'What the server keeps about its installed themes cannot be read. Nothing was changed. The '
                    . 'server\'s log says more.',
            ),
            // The disk's fault, which names a place on it.
            $e::class === \RuntimeException::class => $this->logged(
                $e,
                422,
                ThemeChangeRefused::UNWRITABLE,
                ThemeChangeRefused::unwritable($this->themesDir, $e, false)->getMessage(),
            ),
            default => throw $e,
        };
    }

    /** @param list<string> $list */
    public static function say(
        int $status,
        string $reason,
        string $message,
        array $list = [],
        ?ThemeReview $review = null,
    ): Response {
        return Response::error($message, $status, [
            'reason' => $reason,
            'message' => $message,
            'list' => $list,
            'review' => $review?->toArray(),
        ]);
    }

    /** Of what is there now. Where that cannot be made, why the old one is no good still stands. */
    private function newReview(?ThemeReview $review): ?ThemeReview
    {
        try {
            return $review === null ? null : $this->reviews->again($review);
        } catch (\InvalidArgumentException) {
            return null; // what it was made from is gone
        } catch (\Throwable $e) {
            $this->logger?->error("[Thallo] A theme could not be reviewed again: {$e->getMessage()}");
            return null;
        }
    }

    private function logged(\Throwable $e, int $status, string $reason, string $message): Response
    {
        $this->logger?->error("[Thallo] A theme was not changed: {$e->getMessage()}", [
            'because' => $e->getPrevious()?->getMessage(),
        ]);
        return self::say($status, $reason, $message);
    }
}
