<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\BlocksChangedMeanwhile;
use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\WorkspaceOutOfReach;
use Thallo\Render\Themes\Store\WaitingVersions;

final readonly class ThemeGoingLive
{
    public const DUPLICATE = 'This copy would go live before its blocks were ready. Choose another name and '
        . 'select the theme afterwards.';
    private const CHECK = 'Check the Appearance page to see which version is live before making another change.';

    public function __construct(
        private ThemePartsReader $reader,
        private BlockRegistry $blocks,
        private LiveContentLock $live,
        private ThemeChangeLock $lock,
        private WaitingVersions $waiting,
        private ?TenantContextRunner $runner = null,
    ) {
    }

    private function in(string $uuid, callable $work): mixed
    {
        if ($uuid === '') {
            return $work();
        }
        if ($this->runner === null) {
            throw new WorkspaceOutOfReach();
        }
        return $this->runner->runAsTenant($uuid, $work);
    }

    /** @param list<WorkspaceEffect> $effects */
    public function plan(string $name, string $dir, array $effects, string $action = 'install'): ThemeGoingLivePlan
    {
        if ($effects === [] || !is_dir($dir . '/blocks')) {
            return new ThemeGoingLivePlan();
        }
        $parts = $this->reader->read($dir);
        if ($parts->blocks === [] || $parts->problems !== []) {
            return new ThemeGoingLivePlan();
        }
        $choices = $conflicts = $notices = $lacking = $skipped = $workspaces = [];
        $duplicate = false;
        foreach ($effects as $effect) {
            if ($effect->after !== $name) {
                continue;
            }
            $site = $effect->workspace;
            $label = $site->name ?? 'This site';
            if (!$site->active) {
                $skipped[] = $label;
                continue;
            }
            if ($action === 'duplicate') {
                $duplicate = true;
                continue;
            }
            $uuid = (string) $site->uuid;
            $result = $this->in($uuid, fn () => $this->blocks->plan(
                $name,
                $parts,
                false,
                restore: $action === 'restore',
            ));
            $choice = new ThemeChoicePlan($name, $parts, $result);
            $choices[$uuid] = $choice;
            $workspaces[$uuid] = $label;
            array_push($conflicts, ...$choice->conflicts($label));
            foreach ($result['plans'] as $block) {
                foreach ($block->notices as $message) {
                    $notices[] = "{$label} — {$block->stored->slug}. {$message}";
                }
            }
            if ($result['lacking'] !== []) {
                $lacking[$uuid] = $result['lacking'];
            }
        }
        return new ThemeGoingLivePlan(
            $choices,
            $conflicts,
            $notices,
            $lacking,
            $skipped,
            $duplicate,
            $workspaces,
        );
    }

    /**
     * The note is made only once. A transaction retry repeats only the checks and the database writes.
     * @param \Closure(): Store\WaitingVersion $note
     * @param \Closure(): void $check the same loss and the owner's confirmation, under the live content lock
     * @return ?string advice for the owner after the change
     */
    public function commit(
        ThemeGoingLivePlan $plan,
        ThemeReview $review,
        ?ConfirmedLoss $loss,
        \Closure $note,
        \Closure $check,
        \Closure $step,
    ): ?string {
        $change = $note();
        $sent = false;
        $write = function () use ($step, $plan, $check, $change, &$sent): void {
            $step('content locked');
            $check();
            $step('looked');
            foreach ($plan->choices as $uuid => $choice) {
                $this->in((string) $uuid, fn () => $this->blocks->write(
                    $choice->theme,
                    $choice->parts,
                    $choice->result,
                ));
            }
            $step('written');
            $this->lock->assertHeld();
            $this->waiting->confirm($change->id, $change->theme, $change->version);
            $step('confirmed version');
            $sent = true;
        };

        try {
            $step('waiting');
            $loss === null ? $this->live->whileWriting($write) : $this->live->whileNobodyWrites($write);
        } catch (\Throwable $error) {
            // The connection can go away during COMMIT. A rollback must be known before reporting refusal.
            $confirmed = null;
            try {
                $this->waiting->settle($change->id, $confirmed);
            } catch (\Throwable) {
                if ($sent) {
                    return self::CHECK;
                }
            }
            if ($sent && $confirmed !== false) {
                return self::CHECK;
            }
            if ($error instanceof BlocksChangedMeanwhile) {
                throw new ThemeChangeRefused(ThemeChangeRefused::CHANGED, $error->getMessage(), [], $review, $error);
            }
            throw $error;
        }

        $step('committed');
        try {
            $this->waiting->settle();
        } catch (\Throwable) {
            // Leave the decision to the next lock holder. The transaction has already committed.
            return self::CHECK;
        }
        $step('settled');
        return null;
    }
}
