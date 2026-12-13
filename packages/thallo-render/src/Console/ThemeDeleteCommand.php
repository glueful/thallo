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
 * `render:theme:delete <name> [--yes]` — deletes a theme that nobody uses for good, with every version of it and
 * its hand-copied folder. One that is live somewhere is refused, so there is no `--live`.
 */
#[AsCommand(
    name: 'render:theme:delete',
    description: 'Delete a theme that nobody uses, for good.',
)]
final class ThemeDeleteCommand extends ReviewedThemeCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme to delete');
        parent::configure();
    }

    protected function liveAllows(): ?string
    {
        return null;
    }

    protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string
    {
        $name = (string) $input->getArgument('name');
        $review = static fn (ThemeReviews $reviews): ThemeReview => $reviews->delete($name, ThemeChanges::TERMINAL);
        return $this->reviewAndConfirm($input, $printer, $review, true);
    }

    protected function whyNot(ThemeReview $review): string
    {
        return "\"{$review->destination}\" is in use, as it says above, so it cannot be deleted. Nothing was changed.";
    }
}
