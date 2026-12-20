<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Cache\CacheStore;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLost;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Http\ThemeRefusals;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeConfirmations;
use Thallo\Render\Themes\ThemeReviews;

/** What the admin is told of the content that a change of a theme's files would hide, and how it confirms it. */
final class LiveThemeLossApiTest extends AppTestCase
{
    use HidingThemes;
    use ThemesApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aSiteWithACard();
    }

    protected function tearDown(): void
    {
        $this->signEveryoneOut();
        $this->removeHidingThemes();
        $this->removeWhatWasSent();
        parent::tearDown();
    }

    public function testAReplacementIsRefusedLookedThroughAndConfirmed(): void
    {
        $ada = $this->signIn('loss-owner', ['templates.manage', 'content.view']);
        $name = $this->readyFor('replace');
        $review = $this->replacing($ada, $name);
        $loss = $review['disappears'];
        self::assertSame(
            ['search', 'complete', 'progress', 'asks', 'blocks', 'totals', 'rows', 'rows_hidden'],
            array_keys($loss),
        );
        self::assertSame([
            ['workspace' => null, 'source' => 'region', 'id' => 'footer', 'locale' => null, 'blocks' => ['Card'],
                'seen' => true, 'scheduled_for' => null, 'title' => 'Footer', 'link' => '/regions'],
        ], $loss['rows']);
        $path = "/themes/{$name}/replace";
        $body = ['review' => $review['token'], 'trust' => true, 'live' => true];

        foreach ([[], ['hide_blocks' => true], ['hide_blocks' => ''], ['hide_blocks' => 'another00000']] as $tick) {
            $said = $this->said(409, $ada, 'POST', $path, $body + $tick);
            self::assertSame(['would_hide', 'CONTENT_WOULD_DISAPPEAR', ['Card']], [
                $said['reason'], $said['code'], $said['list'],
            ]);
            self::assertStringEndsWith(
                'Nothing was changed yet. Reload this page if you do not see the list of places.',
                $said['message'],
            );
            self::assertEquals($said['loss'], $said['review']['disappears'], 'the new review has the same one');
            self::assertSame([$loss['totals'], $loss['rows']], [$said['loss']['totals'], $said['loss']['rows']]);
            self::assertNotSame($review['token'], $said['review']['token']);
            self::assertSame('old', $this->homeOf($name));
        }
        // It is the shape that the routes of the search answer.
        $read = $this->said(200, $ada, 'GET', "/v1/admin/content-loss/{$said['loss']['search']}")['loss'];
        self::assertSame($said['loss'], $read);

        $body = ['review' => $said['review']['token'], 'hide_blocks' => $read['search']] + $body;
        $done = $this->said(200, $ada, 'POST', $path, $body);
        self::assertSame([$name, null], [$done['theme'], $done['notice']]);
        self::assertSame('new', $this->homeOf($name));
        self::assertSame($done, $this->said(200, $ada, 'POST', $path, $body), 'sent again, as its answer was lost');
    }

    public function testTemplatesManageAloneSeesNumbersAndNoTitles(): void
    {
        [$entry] = $this->entry();
        $this->saveBody($entry, [self::card()], 'Very secret');
        $this->publisher()->publish($entry, 'en', self::USER);
        $blind = $this->signIn('loss-themes', ['templates.manage']);
        $name = $this->readyFor('replace');
        $upload = $this->uploaded($blind, $this->zip(['templates/index.twig' => 'new']))['upload'];
        $reviewed = $this->send($blind, 'POST', "/themes/{$name}/replace/review", ['upload' => $upload]);
        $review = self::read(200, $reviewed)['review'];
        $refused = $this->send($blind, 'POST', "/themes/{$name}/replace", ['review' => $review['token'],
            'trust' => true, 'live' => true]);
        $search = self::read(409, $refused)['loss']['search'];
        $rows = $this->send($blind, 'GET', "/v1/admin/content-loss/{$search}");
        foreach ([$reviewed, $refused, $rows] as $answer) {
            $said = str_replace('\/', '/', (string) $answer->getContent());
            $words = ['secret', 'Footer', 'footer', '/content/', '/regions', 'locale', 'scheduled_for', $entry];
            foreach ($words as $no) {
                self::assertStringNotContainsString($no, $said);
            }
            self::assertStringContainsString('"rows":[],"rows_hidden":3', $said);
            self::assertStringContainsString('"totals":{"seen":2,"drafts":1,"saved_sections":0}', $said);
            self::assertStringContainsString('"blocks":{"lostcard":"Card"}', $said);
        }
        // Nor does what waits on the disk.
        $stored = implode('', array_map(file_get_contents(...), glob("{$this->incoming()}/reviews/*") ?: []));
        self::assertStringNotContainsString('secret', $stored);
        self::assertStringNotContainsString($entry, $stored);
        // They may confirm it all the same: it is their right to change themes that counts.
        $this->said(200, $blind, 'POST', "/themes/{$name}/replace", ['review' => $review['token'], 'trust' => true,
            'live' => true, 'hide_blocks' => $search]);
        self::assertSame('new', $this->homeOf($name));
    }

    public function testEachRouteTakesTheTick(): void
    {
        $ada = $this->signIn('loss-owner', ['templates.manage', 'content.view']);
        foreach (['install', 'duplicate', 'restore'] as $action) {
            $name = $this->readyFor($action);
            $path = ['install' => '/themes/install', 'duplicate' => '/themes'][$action] ?? "/themes/{$name}/restore";
            $review = match ($action) {
                'install' => $this->reviewed($ada, $this->uploaded($ada)['upload'], $name),
                'duplicate' => $this->said(200, $ada, 'POST', "{$path}/duplicate/review", [
                    'from' => $this->theme(), 'name' => $name,
                ])['review'],
                'restore' => $this->said(200, $ada, 'POST', "{$path}/review")['review'],
            };
            $body = ['review' => $review['token'], 'trust' => true, 'live' => true];
            $said = $this->said(409, $ada, 'POST', $path, $body);
            self::assertSame('would_hide', $said['reason'], $action);
            $body = ['review' => $said['review']['token'], 'hide_blocks' => $said['loss']['search']] + $body;
            self::assertNull($this->said(200, $ada, 'POST', $path, $body)['notice']);
        }
    }

    public function testBeforeTheMigrationsTheAnswerSaysToFinishTheUpdate(): void
    {
        $ada = $this->signIn('loss-update', ['templates.manage', 'content.view']);
        $name = $this->readyFor('replace');
        $review = $this->replacing($ada, $name);
        $upload = $this->uploaded($ada, $this->zip(['templates/index.twig' => 'new']))['upload'];
        $sql = $this->connection()->getPDO();
        $sql->exec('ALTER TABLE block_searches RENAME TO block_searches_later');
        try {
            $said = [
                $this->said(409, $ada, 'POST', "/themes/{$name}/replace/review", ['upload' => $upload]),
                $this->said(409, $ada, 'POST', "/themes/{$name}/replace", ['review' => $review['token'],
                    'trust' => true, 'live' => true]),
            ];
        } finally {
            $sql->exec('ALTER TABLE block_searches_later RENAME TO block_searches');
        }
        foreach ($said as $one) {
            self::assertSame('update', $one['reason']);
            self::assertStringStartsWith('Finish the update first: run the migrations.', $one['message']);
        }
        self::assertSame('old', $this->homeOf($name));
    }

    public function testWhatKeptItFromBeingMadeHasAnAnswer(): void
    {
        $refusals = new ThemeRefusals($this->container()->get(ThemeReviews::class), $this->themesDir());
        $said = self::read(409, $refusals->answer(new LiveContentBusy()));
        self::assertSame('busy', $said['reason']);
        self::assertStringContainsString('nothing was changed', $said['message']);
        $said = self::read(503, $refusals->answer(new LiveContentLost()));
        self::assertSame('lock', $said['reason']);
        self::assertStringContainsString('Nothing was changed', $said['message']);
    }

    /** The answer to the first confirmation may be the one that was lost, and with it what its owner should know. */
    public function testWhatToLookAtIsSaidAgain(): void
    {
        $themes = $this->container()->get(ThemeResolver::class);
        $confirmations = new ThemeConfirmations($themes, $this->container()->get(CacheStore::class));
        $name = $this->copiedByHand('x');
        $review = $this->replaceReview($name, 'new');
        $confirmations->keep($review, $themes->resolve($name)->with('Look at your pages.'));
        self::assertSame('Look at your pages.', $confirmations->made($review->token, self::ADA, 'replace')?->notice);
    }

    /** @return array<string,mixed> */
    private function replacing(array $who, string $name): array
    {
        $upload = $this->uploaded($who, $this->zip(['templates/index.twig' => 'new']))['upload'];
        return $this->said(200, $who, 'POST', "/themes/{$name}/replace/review", ['upload' => $upload])['review'];
    }
}
