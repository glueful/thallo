<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

/** A {@see ReviewedThemeCommand} that makes a theme from a zip, which waits where an upload does meanwhile. */
abstract class ThemeZipCommand extends ReviewedThemeCommand
{
    /**
     * @param \Closure(): ThemeUploads $uploads
     * @param \Closure(): ThemeReviews $reviews
     * @param \Closure(): ThemeChanges $changes
     */
    public function __construct(
        private readonly \Closure $uploads,
        \Closure $reviews,
        \Closure $changes,
        string $themesDir,
    ) {
        parent::__construct($reviews, $changes, $themesDir);
    }

    protected function configure(): void
    {
        $this->addArgument('zip', InputArgument::REQUIRED, 'The zip of the theme');
        parent::configure();
    }

    protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string
    {
        $zip = (string) $input->getArgument('zip');
        if (!is_file($zip) || !is_readable($zip)) {
            $this->refuse("There is no file \"{$zip}\" that this command can read.");
            return null;
        }
        $uploads = ($this->uploads)();
        $upload = $uploads->stage($zip, ThemeChanges::TERMINAL);
        $discard = static function () use ($uploads, $upload): void {
            try {
                $uploads->discard($upload, ThemeChanges::TERMINAL);
            } catch (\RuntimeException) {
                // What stays goes when its hour is over.
            }
        };
        $this->waits($discard);
        try {
            $dir = (string) $uploads->dir($upload, ThemeChanges::TERMINAL);
            $review = fn (ThemeReviews $reviews): ThemeReview => $this->review($reviews, $input, $upload, $dir);
            return $this->reviewAndConfirm($input, $printer, $review, true);
        } finally {
            $discard();
        }
    }

    /** @param string $dir where the upload is */
    abstract protected function review(
        ThemeReviews $reviews,
        InputInterface $input,
        string $upload,
        string $dir,
    ): ThemeReview;
}
