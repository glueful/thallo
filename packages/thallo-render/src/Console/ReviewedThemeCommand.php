<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeText;

/**
 * Changes a theme from a terminal, by the same review and confirmation as the admin. What visitors would see at
 * once takes `--live`, and then still an answer, or `--yes`: neither does it alone in a script.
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
        $live = $this->liveAllows();
        $live === null ?: $this->addOption('live', null, InputOption::VALUE_NONE, $live);
        $this->addOption('yes', null, InputOption::VALUE_NONE, 'Do not ask');
    }

    /** @return ?string what `--live` says it does; null: the command changes nothing that visitors see */
    protected function liveAllows(): ?string
    {
        return 'Allow a name that is in use: the theme is live there at once';
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $done = $this->make($input, new ThemeReviewPrinter($output));
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            // A disk's fault says nothing to an owner: whose folder it is does.
            $this->refuse(($e::class === \RuntimeException::class
                ? ThemeChangeRefused::unwritable($this->themesDir, $e, true)
                : $e)->getMessage());
            return self::FAILURE;
        }
        if ($done === null) {
            return self::FAILURE;
        }
        $this->success(ThemeText::plain($done));
        return self::SUCCESS;
    }

    /**
     * @return ?string what was done; null: nothing, and why was said
     * @throws \InvalidArgumentException|\RuntimeException
     */
    abstract protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string;

    /** Why a review cannot be confirmed, whatever the answer. */
    abstract protected function whyNot(ThemeReview $review): string;

    /**
     * @param \Closure(ThemeReviews): ThemeReview $review
     * @param bool $alwaysAsks whether it asks also where nothing would be live
     * @return ?string {@see make()}
     */
    protected function reviewAndConfirm(
        InputInterface $input,
        ThemeReviewPrinter $printer,
        \Closure $review,
        bool $alwaysAsks,
    ): ?string {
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
            $live = $input->hasOption('live') && $input->getOption('live');
            if ($liveOn !== [] && !$live) {
                $where = implode(', ', $liveOn);
                $this->refuse(in_array($review->action, ['replace', 'restore'], true)
                    ? "This would change at once what visitors see on {$where}, so nothing was changed. To do it all "
                        . 'the same, add --live.'
                    : "\"{$review->destination}\" is in use: it is the chosen theme of {$where}. The new theme would "
                        . 'be live there at once, so nothing was changed. Choose another name, or add --live.');
                return null;
            }
            if ($asks && !$input->getOption('yes') && !$this->agrees($review, $liveOn)) {
                return null;
            }
            return $this->confirmed($review, $live);
        } finally {
            $reviews->used($review); // nobody else has its token
        }
    }

    private function confirmed(ThemeReview $review, bool $live): string
    {
        $changes = ($this->changes)();
        ['token' => $token, 'destination' => $name] = $review->toArray();
        $user = ThemeChanges::TERMINAL;
        if ($review->action === 'delete') {
            $left = $changes->delete($token, $user);
            return "Theme '{$name}' is deleted" . ($left === null ? '.' : ", but not all of its files. {$left}");
        }
        $theme = match ($review->action) {
            'install' => $changes->install($token, $user, $live),
            'duplicate' => $changes->duplicate($token, $user, $live),
            'replace' => $changes->replace($token, $user, $live),
            'restore' => $changes->restore($token, $user, $live),
        };
        return match ($review->action) {
            'replace' => "Theme '{$name}' was replaced. To go back: php glueful render:theme:restore {$name}",
            'restore' => "Theme '{$name}' is back at its previous version. The same command undoes it.",
            default => "Theme '{$theme->name}' created at {$theme->dir}.",
        };
    }

    /** @param list<string> $liveOn */
    private function agrees(ThemeReview $review, array $liveOn): bool
    {
        $name = $review->destination;
        $question = match ($review->action) {
            'install' => "Do you trust where this theme came from, and install it as \"{$name}\"",
            'duplicate' => "Make the copy \"{$name}\"",
            'replace' => "Do you trust where this theme came from, and replace \"{$name}\" with it",
            'restore' => "Go back to the previous version of \"{$name}\"",
            'delete' => "Delete \"{$name}\" for good",
        };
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
