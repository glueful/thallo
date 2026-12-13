<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Thallo\Render\Themes\Store\ThemeManifest;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;

/**
 * `render:theme:install <zip> [--name=] [--live] [--yes]` — installs a theme from a zip, where the site itself
 * cannot write to themes/ or takes no upload of that size. It says what the theme is first, and asks.
 */
#[AsCommand(
    name: 'render:theme:install',
    description: 'Install a theme from a zip.',
)]
final class ThemeInstallCommand extends ThemeZipCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->addOption('name', null, InputOption::VALUE_REQUIRED, 'The name to install it under, in place of the '
            . 'one in its theme.json');
    }

    protected function review(ThemeReviews $reviews, InputInterface $input, string $upload, string $dir): ThemeReview
    {
        $name = $input->getOption('name') ?? ThemeManifest::nameFor($dir);
        return $reviews->install($upload, ThemeChanges::TERMINAL, (string) $name);
    }

    protected function otherName(): string
    {
        return 'Use --name=another-name.';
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
