<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;

/**
 * `render:theme:clone <name> [--from=default] [--live] [--yes]` — scaffold a new app theme by
 * copying an existing one into themes/{name}/. The CLI form works on every
 * deployment (the Theme editor's clone button needs a writable app dir); the copied theme
 * inherits nothing implicitly — it IS a full copy, editable in place or via
 * the Theme editor's per-theme DB overrides. It only asks where the copy would be live at once.
 */
#[AsCommand(
    name: 'render:theme:clone',
    description: 'Clone a theme into a new themes/{name} directory.',
)]
final class ThemeCloneCommand extends ReviewedThemeCommand
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The new theme name (lowercase, dashes/underscores)');
        $this->addOption('from', null, InputOption::VALUE_REQUIRED, 'Source theme to copy', 'default');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $exit = parent::execute($input, $output);
        if ($exit === self::SUCCESS) {
            $this->line('Edit it on disk or in the admin under Site › Theme editor (per-theme overrides).');
        }
        return $exit;
    }

    protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string
    {
        $name = (string) $input->getArgument('name');
        $from = (string) $input->getOption('from');
        return $this->reviewAndConfirm(
            $input,
            $printer,
            static fn (ThemeReviews $reviews): ThemeReview => $reviews->duplicate($from, ThemeChanges::TERMINAL, $name),
            false,
        );
    }

    protected function otherName(): string
    {
        return 'To give another one: php glueful render:theme:clone another-name';
    }

    protected function whyNot(ThemeReview $review): string
    {
        $shown = $review->toArray();
        return $shown['taken'] ?? (array_filter($shown['conflicts'], static fn (array $c): bool => $c['refuses']) !== []
            ? 'What was changed under this name in the Theme editor does not work with this theme, as listed above. '
                . 'Nothing was changed. Choose another name.'
            : "Theme \"{$review->source}\" has problems, so it cannot be copied. "
                . "To see them: php glueful render:theme:check {$review->source}");
    }
}
