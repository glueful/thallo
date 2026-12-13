<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeText;

/**
 * Makes a theme from a terminal, by the same review and confirmation as the admin. What would be live at once
 * takes `--live`, and then still an answer, or `--yes`: neither does it alone in a script.
 */
abstract class ReviewedThemeCommand extends BaseCommand
{
    /**
     * @param \Closure(): ThemeReviews $reviews built when the command runs: the console builds every command
     * @param \Closure(): ThemeChanges $changes the same
     */
    public function __construct(
        private readonly \Closure $reviews,
        private readonly \Closure $changes,
        private readonly string $themesDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('live', null, InputOption::VALUE_NONE, 'Allow a name that is in use: the theme is live there '
            . 'at once');
        $this->addOption('yes', null, InputOption::VALUE_NONE, 'Do not ask');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $theme = $this->make($input, new ThemeReviewPrinter($output));
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            // A disk's fault says nothing to an owner: whose folder it is does.
            $this->refuse(($e::class === \RuntimeException::class
                ? ThemeChangeRefused::unwritable($this->themesDir, $e, true)
                : $e)->getMessage());
            return self::FAILURE;
        }
        if ($theme === null) {
            return self::FAILURE;
        }
        $this->success(ThemeText::plain(sprintf("Theme '%s' created at %s.", $theme->name, $theme->dir)));
        return self::SUCCESS;
    }

    /**
     * @return ?ResolvedTheme null: it was not made, and why was said
     * @throws \InvalidArgumentException|\RuntimeException
     */
    abstract protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?ResolvedTheme;

    /** Why a review cannot be confirmed, whatever the answer. */
    abstract protected function whyNot(ThemeReview $review): string;

    /**
     * @param \Closure(ThemeReviews): ThemeReview $review
     * @param bool $alwaysAsks whether it asks also where nothing would be live
     */
    protected function reviewAndConfirm(
        InputInterface $input,
        ThemeReviewPrinter $printer,
        \Closure $review,
        bool $alwaysAsks,
    ): ?ResolvedTheme {
        $reviews = ($this->reviews)();
        $review = $review($reviews);
        try {
            $liveOn = ThemeReviewPrinter::liveOn($review);
            $asks = $alwaysAsks || $liveOn !== [];
            if ($asks) {
                $printer->review($review);
            }
            if (!$review->installable()) {
                $this->refuse($this->whyNot($review));
                return null;
            }
            $live = (bool) $input->getOption('live');
            if ($liveOn !== [] && !$live) {
                $this->refuse("\"{$review->destination}\" is in use: it is the chosen theme of "
                    . implode(', ', $liveOn) . '. The new theme would be live there at once, so nothing was changed. '
                    . 'Choose another name, or add --live.');
                return null;
            }
            if ($asks && !$input->getOption('yes') && !$this->agrees($review, $liveOn)) {
                return null;
            }
            $changes = ($this->changes)();
            return match ($review->action) {
                'install' => $changes->install($review->token, ThemeChanges::TERMINAL, $live),
                'duplicate' => $changes->duplicate($review->token, ThemeChanges::TERMINAL, $live),
            };
        } finally {
            $reviews->used($review); // nobody else has its token
        }
    }

    /** @param list<string> $liveOn */
    private function agrees(ThemeReview $review, array $liveOn): bool
    {
        $question = $review->action === 'install'
            ? "Do you trust where this theme came from, and install it as \"{$review->destination}\""
            : "Make the copy \"{$review->destination}\"";
        $question .= $liveOn === [] ? '?' : ', live at once where it says above?';
        try {
            $agrees = $this->isInteractive() ? $this->confirm($question) : null;
        } catch (MissingInputException) {
            $agrees = null; // nobody is there to answer, though nothing said so
        }
        if ($agrees === null) {
            $this->refuse('Nothing was changed: there was nobody to ask. Run it in a terminal, or add --yes.');
        } elseif (!$agrees) {
            $this->line('Nothing was changed.');
        }
        return $agrees === true;
    }

    protected function refuse(string $why): void
    {
        $this->error(ThemeText::plain($why));
    }
}
