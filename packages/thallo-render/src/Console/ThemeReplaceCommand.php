<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;

/**
 * `render:theme:replace <name> <zip> [--live] [--yes]` — puts a newer version of a theme in the place of the one
 * that is there, which `render:theme:restore` goes back to.
 */
#[AsCommand(
    name: 'render:theme:replace',
    description: 'Replace a theme with another version of it from a zip.',
)]
final class ThemeReplaceCommand extends ThemeZipCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme to replace');
        parent::configure();
    }

    protected function liveAllows(): string
    {
        return 'Allow it where the theme is live: visitors get the new version at once';
    }

    protected function review(ThemeReviews $reviews, InputInterface $input, string $upload, string $dir): ThemeReview
    {
        return $reviews->replace($upload, ThemeChanges::TERMINAL, (string) $input->getArgument('name'));
    }

    protected function whyNot(ThemeReview $review): string
    {
        $check = $review->toArray()['check'];
        return $check['passes']
            ? 'What was changed in the Theme editor does not work with this theme, as listed above. Nothing was '
                . 'changed.'
            : 'The theme has ' . ThemeReviewPrinter::count(count($check['problems']), 'problem') . ', listed above, so '
                . "it cannot replace \"{$review->destination}\". Nothing was changed.";
    }
}
