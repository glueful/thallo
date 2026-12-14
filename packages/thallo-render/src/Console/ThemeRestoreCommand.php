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
 * `render:theme:restore <name> [--live] [--yes]` — goes back to the version of a theme before its last
 * replacement. Done again, it undoes that.
 */
#[AsCommand(
    name: 'render:theme:restore',
    description: 'Go back to the previous version of a theme.',
)]
final class ThemeRestoreCommand extends ReviewedThemeCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme to put back');
        parent::configure();
    }

    protected function liveAllows(): string
    {
        return 'Allow it where the theme is live: visitors get the previous version at once';
    }

    protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string
    {
        $name = (string) $input->getArgument('name');
        $review = static fn (ThemeReviews $reviews): ThemeReview => $reviews->restore($name, ThemeChanges::TERMINAL);
        return $this->reviewAndConfirm($input, $printer, $review, true);
    }

    protected function whyNot(ThemeReview $review): string
    {
        $isRefused = static fn (array $conflict): bool => $conflict['refuses'];
        return array_filter($review->toArray()['conflicts'], $isRefused) !== []
            ? 'What was changed in the Theme editor does not work with the previous version, as listed above. Nothing '
                . 'was changed.'
            : "The previous version of \"{$review->destination}\" has problems, listed above, so it cannot be put "
                . 'back. Nothing was changed.';
    }
}
