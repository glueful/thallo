<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Exception\MissingInputException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeNameRefused;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeText;

/**
 * Changes a theme from a terminal, by the same review and confirmation as the admin. What visitors would see at
 * once takes `--live`, and then still an answer, or `--yes`: neither does it alone in a script. Where visitors would
 * lose content it prints all of it, and takes an answer to that alone, or `--hide-blocks`.
 */
abstract class ReviewedThemeCommand extends BaseCommand
{
    /** @var list<\Closure(): void> what removes what waits for the answer, the last first */
    private array $waiting = [];

    private bool $isChanging = false;

    /** The command that undoes what was done; empty: none is said. */
    private string $wayBack = '';

    /** What the owner should know of the change that was made. */
    private ?string $notice = null;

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
        if ($live !== null) {
            $this->addOption('live', null, InputOption::VALUE_NONE, $live);
            $this->addOption('hide-blocks', null, InputOption::VALUE_NONE, 'Allow it where visitors lose content, '
                . 'because the theme does not show a block they see now. Every place is printed first, with its title '
                . 'and from every workspace: whoever runs this can read all of them');
        }
        $this->addOption('yes', null, InputOption::VALUE_NONE, 'Do not ask');
    }

    /** @return ?string what `--live` says it does; null: the command changes nothing that visitors see */
    protected function liveAllows(): ?string
    {
        return 'Allow a name that is in use: the theme is live there at once';
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        [$this->waiting, $this->isChanging, $this->wayBack, $this->notice] = [[], false, '', null];
        try {
            $done = $this->make($input, new ThemeReviewPrinter($output));
        } catch (ThemeNameRefused $e) {
            $this->refuse("{$e->getMessage()} {$this->otherName()}");
            return self::FAILURE;
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            // A disk's fault says nothing to an owner: whose folder it is does.
            $this->refuse(match (true) {
                $e::class === \RuntimeException::class
                    => ThemeChangeRefused::unwritable($this->themesDir, $e, true)->getMessage(),
                // Something was published after the places were printed.
                $e instanceof ThemeChangeRefused && $e->loss !== null
                    => 'What visitors would lose has changed since it was listed. Nothing was changed. Run the '
                        . 'command again.',
                default => $e->getMessage(),
            });
            return self::FAILURE;
        }
        if ($done === null) {
            return self::FAILURE;
        }
        $this->success(ThemeText::plain($done));
        $this->notice === null ?: $this->warning($this->notice);
        if ($this->wayBack !== '') {
            // Not in the block above, which would break it into lines: it is there to be copied.
            $this->line('To go back:');
            $this->line("  {$this->wayBack}");
        }
        return self::SUCCESS;
    }

    /**
     * Ctrl-C and a stop. Only in a terminal: PHP waits on for any other input after a signal that is handled.
     *
     * @return list<int>
     */
    public function getSubscribedSignals(): array
    {
        return SignalRegistry::isSupported() && stream_isatty(\STDIN) ? [\SIGINT, \SIGTERM] : [];
    }

    /** Removes what waits for the answer. Once the change began it ends it, as if nothing had asked. */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if ($this->isChanging) {
            pcntl_signal($signal, \SIG_DFL);
            !function_exists('posix_kill') ?: posix_kill((int) getmypid(), $signal);
            return 128 + $signal;
        }
        foreach ($this->waiting as $remove) {
            $remove();
        }
        return 128 + $signal;
    }

    /** @param \Closure(): void $remove what to do when it is stopped before it changes anything */
    protected function waits(\Closure $remove): void
    {
        array_unshift($this->waiting, $remove);
    }

    /**
     * @return ?string what was done; null: nothing, and why was said
     * @throws \InvalidArgumentException|\RuntimeException
     */
    abstract protected function make(InputInterface $input, ThemeReviewPrinter $printer): ?string;

    /** How a new theme is given another name; a command that makes none needs not say it. */
    protected function otherName(): string
    {
        return '';
    }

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
        $this->waits(static fn () => $reviews->used($review));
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
            $loss = $this->everythingHidden($reviews, $review, $printer);
            $mustAsk = $loss?->asks === true && !$input->getOption('hide-blocks');
            if ($mustAsk && ($input->getOption('yes') || !$this->isInteractive())) {
                $this->refuse('Visitors would lose content in '
                    . ThemeReviewPrinter::count($loss->totals['seen'], 'place') . ', listed above, so nothing was '
                    . 'changed. To hide it all the same, add --hide-blocks.');
                return null;
            }
            if ($asks && !$input->getOption('yes') && !$this->agrees($review, $liveOn)) {
                return null;
            }
            if ($mustAsk && !$this->answersYes('Hide the content listed above from your visitors?', 'hide-blocks')) {
                return null;
            }
            return $this->confirmed($review, $live, $liveOn !== [], $loss?->search);
        } catch (LiveContentBusy) {
            throw new \InvalidArgumentException('Content is being published just now, so nothing was changed. Try '
                . 'again in a moment.');
        } finally {
            $reviews->used($review); // nobody else has its token
        }
    }

    /** Looks for all that visitors would lose, however long it takes, and prints each place. */
    private function everythingHidden(
        ThemeReviews $reviews,
        ThemeReview $review,
        ThemeReviewPrinter $printer,
    ): ?ContentLoss {
        $said = -1;
        $loss = $reviews->everythingHidden($review, function (int $progress) use (&$said): void {
            $progress === $said ?: $this->line("Looking for content that this theme would hide: {$progress}%");
            $said = $progress;
        });
        $loss === null ?: $printer->hidden($loss, $reviews->placesHidden($review, $loss));
        return $loss;
    }

    /** @param ?string $hideBlocks the search whose every place was printed */
    private function confirmed(ThemeReview $review, bool $live, bool $isLive, ?string $hideBlocks): string
    {
        $changes = ($this->changes)();
        $this->isChanging = true;
        ['token' => $token, 'destination' => $name] = $review->toArray();
        $user = ThemeChanges::TERMINAL;
        if ($review->action === 'delete') {
            $left = $changes->delete($token, $user);
            return "Theme '{$name}' is deleted" . ($left === null ? '.' : ", but not all of its files. {$left}");
        }
        $theme = match ($review->action) {
            'install' => $changes->install($token, $user, $live, $hideBlocks),
            'duplicate' => $changes->duplicate($token, $user, $live, $hideBlocks),
            'replace' => $changes->replace($token, $user, $live, $hideBlocks),
            'restore' => $changes->restore($token, $user, $live, $hideBlocks),
        };
        $this->notice = $theme->notice;
        if ($review->action === 'replace') {
            $this->wayBack = "php glueful render:theme:restore {$name}" . ($isLive ? ' --live' : '');
        }
        return match ($review->action) {
            'replace' => "Theme '{$name}' was replaced.",
            'restore' => "Theme '{$name}' is back at its previous version."
                . ($review->toArray()['keeps_current'] === false ? '' : ' The same command undoes it.'),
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
        return $this->answersYes($question . ($liveOn === [] ? '?' : ', live at once where it says above?'), 'yes');
    }

    /** @param string $option what stands in for an answer where nobody can give one */
    private function answersYes(string $question, string $option): bool
    {
        try {
            // As long as the review can be confirmed. With a limit, a signal is heard while it waits.
            $ask = (new ConfirmationQuestion($question, false))->setTimeout(ThemeIncoming::LIFETIME);
            $agrees = $this->isInteractive() ? $this->io->askQuestion($ask) : null;
            // An input that is closed gives the default, and says only then that nobody is there.
            $agrees = $this->isInteractive() ? $agrees : null;
        } catch (MissingInputException) {
            $agrees = null; // nobody is there to answer, though nothing said so
        }
        if ($agrees === null) {
            $this->refuse('Nothing was changed: there was nobody to ask. Run it in a terminal, or add '
                . "--{$option}.");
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
