<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeManifest;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

/**
 * `render:theme:install <zip> [--name=] [--live] [--yes]` — installs a theme from a zip, where the site itself
 * cannot write to themes/ or takes no upload of that size. It says what the theme is first, and asks.
 */
#[AsCommand(
    name: 'render:theme:install',
    description: 'Install a theme from a zip.',
)]
final class ThemeInstallCommand extends ReviewedThemeCommand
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
        $this->addOption('name', null, InputOption::VALUE_REQUIRED, 'The name to install it under, in place of the '
            . 'one in its theme.json');
        parent::configure();
    }

    protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?ResolvedTheme
    {
        $zip = (string) $input->getArgument('zip');
        if (!is_file($zip) || !is_readable($zip)) {
            $this->refuse("There is no file \"{$zip}\" that this command can read.");
            return null;
        }
        $uploads = ($this->uploads)();
        $upload = $uploads->stage($zip, ThemeChanges::TERMINAL);
        try {
            $name = $input->getOption('name')
                ?? ThemeManifest::nameFor((string) $uploads->dir($upload, ThemeChanges::TERMINAL));
            return $this->reviewAndConfirm(
                $input,
                $printer,
                static fn (ThemeReviews $reviews): ThemeReview
                    => $reviews->install($upload, ThemeChanges::TERMINAL, (string) $name),
                true,
            );
        } finally {
            try {
                $uploads->discard($upload, ThemeChanges::TERMINAL);
            } catch (\RuntimeException) {
                // What stays goes when its hour is over.
            }
        }
    }

    protected function whyNot(ThemeReview $review): string
    {
        $shown = $review->toArray();
        return match (true) {
            $shown['taken'] !== null => "{$shown['taken']} Here that is --name=another-name.",
            !$shown['check']['passes'] => 'The theme has '
                . ThemeReviewPrinter::count(count($shown['check']['problems']), 'problem')
                . ', listed above, so it cannot be installed. Nothing was changed.',
            default => 'What was changed under this name in the Theme editor does not work with this theme, as listed '
                . 'above. Nothing was changed. Use --name=another-name.',
        };
    }
}
