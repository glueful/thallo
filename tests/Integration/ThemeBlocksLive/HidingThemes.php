<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentWouldDisappear;
use Thallo\Core\Tests\Integration\ThemeBlocks\LostBlocks;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\ThemeReview;

/**
 * A site that shows a block in its footer, and for each way to change a theme's files one that would hide it.
 */
trait HidingThemes
{
    use LostBlocks;
    use ReplacedThemes;

    private const CARD = ['templates/blocks/lostcard.twig' => 'card'];

    /** @return array<string,array{string}> */
    public static function actions(): array
    {
        $names = ['install', 'duplicate', 'replace', 'restore'];
        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    private function aSiteWithACard(): void
    {
        $this->blocksToLose();
        $this->region('footer', [self::card()]);
    }

    /** Makes the site ready for a change that hides the block. @return string the name of the theme it is made to */
    private function readyFor(string $action): string
    {
        if ($action === 'replace') {
            $name = $this->copiedByHand('old', self::CARD);
        } elseif ($action === 'restore') {
            $name = $this->copiedByHand('older');
            $this->replaceWith($name, 'old', self::CARD);
        } else {
            // Its theme is not there, so it is served with the shipped one, which was given the block.
            $name = $this->free();
            $this->edit('default', 'blocks/lostcard.twig', 'card');
        }
        $this->choose($name);
        $this->nextRequest();
        return $name;
    }

    private function reviewOfHiding(string $action, string $name): ThemeReview
    {
        $reviews = $this->services()->reviews();
        return match ($action) {
            'install' => $reviews->install($this->upload(['templates/index.twig' => 'new']), self::ADA, $name),
            'duplicate' => $reviews->duplicate($this->theme(['templates/index.twig' => 'new']), self::ADA, $name),
            'replace' => $this->replaceReview($name, 'new'),
            'restore' => $reviews->restore($name, self::ADA),
        };
    }

    /** @param array<string,mixed> $with {@see \Thallo\Core\Tests\Support\ThemeChangeServices::changes()} */
    private function confirm(ThemeReview $review, ?string $hideBlocks, array $with = []): ResolvedTheme
    {
        $this->nextRequest();
        return $this->services()->changes(...$with)->{$review->action}($review->token, self::ADA, true, $hideBlocks);
    }

    /** @return array<string,mixed> all that a change of it would have changed */
    private function stateOf(string $name): array
    {
        $this->nextRequest();
        return [
            'record' => @file_get_contents("{$this->themesDir()}/.installed/{$name}.json"),
            'versions' => $this->versionsOnDisk($name),
            'folder' => is_dir($this->themeDir($name)),
            'home' => $this->homeOf($name),
            'copies' => $this->copies(),
        ];
    }

    /** The site's own search, and what is done before each thing it is asked. Where that is false, it finds nothing. */
    private function searching(\Closure $before): ContentLossSearch
    {
        return new class ($this->container()->get(ContentLossSearch::class), $before) implements ContentLossSearch {
            public function __construct(private readonly ContentLossSearch $real, private readonly \Closure $before)
            {
            }

            public function start(string $user, string $about, array $lost, float $seconds = 5.0): ContentLoss
            {
                return $this->real->start($user, $about, $lost, ($this->before)('start') ?? $seconds);
            }

            public function resume(string $search, string $user, float $seconds = 5.0): ?ContentLoss
            {
                return $this->real->resume($search, $user, ($this->before)('resume') ?? $seconds);
            }

            public function find(
                string $search,
                string $user,
                int $offset = 0,
                int $limit = self::ROWS,
            ): ?ContentLoss {
                $found = $this->real->find($search, $user, $offset, $limit);
                return ($this->before)('find') === false ? null : $found;
            }

            public function assertConfirmed(
                string $search,
                bool $isConfirmed,
                string $user,
                string $about,
                array $lost,
            ): void {
                ($this->before)('assertConfirmed');
                $this->real->assertConfirmed($search, $isConfirmed, $user, $about, $lost);
            }

            public function keep(ContentWouldDisappear $refusal, float $seconds = 5.0): ContentLoss
            {
                return $this->real->keep($refusal, ($this->before)('keep') ?? $seconds);
            }
        };
    }

    /** The edit of the shipped theme goes too. */
    private function removeHidingThemes(): void
    {
        $this->connection()->getPDO()->exec('DELETE FROM render_template_versions WHERE template_uuid IN'
            . " (SELECT uuid FROM render_templates WHERE theme = 'default')");
        $this->connection()->table('render_templates')->where(['theme' => 'default'])->delete();
        $this->choose(null);
        $this->removeReviewedThemes();
    }
}
