<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

use Glueful\Http\Response;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLost;
use Thallo\Contracts\Themes\ContentLossTitles;
use Thallo\Contracts\Themes\ContentLossUnavailable;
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
 * under `error.details`, and never a place on the server's disk. Where visitors would lose content, `code` and
 * `loss` come with them, as they do where a theme is chosen in the settings.
 */
final class ThemeRefusals
{
    public function __construct(
        private readonly ThemeReviews $reviews,
        private readonly string $themesDir,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?ContentLossTitles $titles = null,
    ) {
    }

    /**
     * A review as whoever asks may read it: content is named only to those who may view it in its workspace.
     *
     * @return array<string,mixed>
     */
    public function shown(ThemeReview $review, ?Request $request): array
    {
        $loss = $review->disappears;
        return $review->toArray(
            $loss === null || $request === null ? null : $this->titles?->for($loss, $request),
        );
    }

    /**
     * @param ?Request $request the one that is answered; without it no place in the content is named
     * @throws \Throwable what is no refusal, as it is
     */
    public function answer(\Throwable $e, ?Request $request = null): Response
    {
        return match (true) {
            $e instanceof ThemeChangeRefused && $e->loss !== null => $this->wouldHide($e, $request),
            $e instanceof ThemeChangeRefused => $e->reason === ThemeChangeRefused::CHANGED
                ? self::say(409, $e->reason, $e->getMessage(), $e->list, $this->again($e, $request))
                : self::say(422, $e->reason, $e->getMessage(), $e->list),
            $e instanceof ThemeUploadRefused => self::say($e->status, $e->reason, $e->getMessage()),
            $e instanceof ThemeArchiveRefused,
            $e instanceof \InvalidArgumentException => self::say(422, 'invalid', $e->getMessage()),
            $e instanceof ThemeChangeBusy => self::say(409, 'busy', $e->getMessage()),
            $e instanceof ContentLossUnavailable => self::say(409, $e->reason, $e->getMessage()),
            $e instanceof LiveContentBusy => self::say(409, 'busy', 'Content is being published just now, so nothing '
                . 'was changed. Try again in a moment.'),
            $e instanceof LiveContentLost,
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

    /**
     * @param list<string> $list
     * @param ?array<string,mixed> $review as {@see shown()} has it
     * @param array<string,mixed> $more
     */
    public static function say(
        int $status,
        string $reason,
        string $message,
        array $list = [],
        ?array $review = null,
        array $more = [],
    ): Response {
        return Response::error($message, $status, [
            'reason' => $reason,
            'message' => $message,
            'list' => $list,
            'review' => $review,
        ] + $more);
    }

    private function wouldHide(ThemeChangeRefused $e, ?Request $request): Response
    {
        $loss = $request === null ? null : $this->titles?->for($e->loss, $request);
        // A page that was open over an update has no list to show, and no box to tick.
        $message = $e->getMessage()
            . ($e->loss->complete && $e->loss->asks ? ' Reload this page if you do not see the list of places.' : '');
        return self::say(409, $e->reason, $message, $e->list, $this->again($e, $request), [
            'code' => 'CONTENT_WOULD_DISAPPEAR',
            'loss' => ($loss ?? $e->loss->withoutRows())->toArray(),
        ]);
    }

    /**
     * A review of what is there now. Where that cannot be made, why the old one is no good still stands.
     *
     * @return ?array<string,mixed>
     */
    private function again(ThemeChangeRefused $e, ?Request $request): ?array
    {
        try {
            return $e->review === null
                ? null
                : $this->shown($this->reviews->again($e->review, $e->loss), $request);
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
