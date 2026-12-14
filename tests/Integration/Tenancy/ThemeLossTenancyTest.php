<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Bindings\Binding;
use Glueful\Database\Connection;
use Glueful\Helpers\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\HidingThemes;
use Thallo\Core\Tests\Integration\ThemeChanges\ThemesApi;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Console\ThemeRestoreCommand;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;

/**
 * Content that a change of a theme's files would hide in several workspaces, under real enforcement. Opt-in, like
 * every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ThemeLossTenancyTest extends RetrofittedTenantTestCase
{
    use HidingThemes;
    use ThemesApi;

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->armFullResolution();
        $this->inEach(fn () => $this->aSiteWithACard());
    }

    protected function tearDown(): void
    {
        $this->set(self::$tenantBUuid, 'active');
        $this->runAsSystem(function (): void {
            $this->signedIn === [] ?: $this->connection()->table('tenant_memberships')
                ->whereIn('user_uuid', $this->signedIn)->delete();
            $this->removeWhatWasSent();
        });
        parent::tearDown();
    }

    #[DataProvider('actions')]
    public function testEachActionAsksOnEveryWorkspaceItReaches(string $action): void
    {
        $name = $this->inUseByBoth($action);
        $review = $this->reviewOfHiding($action, $name);
        self::assertSame([true, true, 2], [$review->disappears?->complete, $review->disappears?->asks,
            $review->disappears?->totals['seen']]);
        self::assertEqualsCanonicalizing(
            [self::$tenantAUuid, self::$tenantBUuid],
            array_keys((array) $review->disappears?->places),
        );
        $was = $this->stateOf($name);
        $this->refusal(ThemeChangeRefused::WOULD_HIDE, fn () => $this->confirm($review, null));

        // What only one of them publishes makes the list of both untrue.
        $this->runAsTenant(self::$tenantBUuid, fn () => $this->region('header', [self::card()]));
        $refused = $this->refusal(
            ThemeChangeRefused::WOULD_HIDE,
            fn () => $this->confirm($review, $review->search),
        );
        self::assertSame(3, $refused->loss?->totals['seen']);
        self::assertSame($was, $this->stateOf($name));
        $this->confirm($review, $refused->loss->search);
        self::assertNotSame($was, $this->stateOf($name));
    }

    public function testAWorkspaceThatIsNotActiveAsksForNothingAndIsNamed(): void
    {
        $name = $this->inUseByBoth('replace');
        $this->set(self::$tenantBUuid, 'suspended');
        $review = $this->reviewOfHiding('replace', $name);
        self::assertSame(1, $review->disappears?->totals['seen']);
        self::assertSame(['"Tenant B" is not active now and uses this theme. Once it is active again, its visitors '
            . 'will no longer see these blocks: Card.'], $review->toArray()['notices']);

        // Where it is the only one, there is no search at all.
        $this->runAsTenant(self::$tenantAUuid, fn () => $this->choose(null));
        $review = $this->reviewOfHiding('replace', $name);
        self::assertNull($review->disappears);
        self::assertCount(1, $review->toArray()['notices']);

        $deleting = $this->services()->reviews()->delete($name, self::ADA)->toArray();
        self::assertNull($deleting['disappears']);
        self::assertStringContainsString(
            'its visitors will see "default", which does not show these blocks: Card.',
            implode(' ', $deleting['notices']),
        );
        $this->confirm($review, null);
        self::assertSame('new', $this->homeOf($name));
    }

    /** @return array<string,array{string, string}> */
    public static function turns(): array
    {
        return ['suspended' => ['active', 'suspended'], 'active again' => ['suspended', 'active']];
    }

    #[DataProvider('turns')]
    public function testAWorkspaceThatTurnsMeanwhileMakesANewReview(string $was, string $turns): void
    {
        $name = $this->inUseByBoth('replace');
        foreach (['after the review', 'after the checks', 'under the lock'] as $when) {
            $this->set(self::$tenantBUuid, $was);
            $review = $this->reviewOfHiding('replace', $name);
            $before = $this->stateOf($name);
            $turn = fn () => $this->set(self::$tenantBUuid, $turns);
            $when !== 'after the review' ?: $turn();
            $with = match ($when) {
                'after the checks' => ['step' => static fn (string $step) => $step !== 'placed' ?: $turn()],
                'under the lock' => ['hidden' => $this->services()->hidden($this->searching(
                    static fn (string $what) => $what === 'assertConfirmed' ? $turn() : null,
                ))],
                default => [],
            };
            $refused = $this->refusal(
                ThemeChangeRefused::CHANGED,
                fn () => $this->confirm($review, $review->search, $with),
            );
            self::assertSame($before, $this->stateOf($name), $when);
            $new = $this->services()->reviews()->again($refused->review);
            self::assertSame($turns === 'active' ? 2 : 1, $new->disappears?->totals['seen'], $when);
        }
        $this->confirm($new, $new->search);
        self::assertSame('new', $this->homeOf($name));
    }

    /** It was read as an active one, and is suspended as the search gets to it. */
    public function testAWorkspaceSuspendedDuringTheReviewHasItMadeAgain(): void
    {
        $name = $this->inUseByBoth('replace');
        $times = 0;
        $searches = $this->searching(function () use (&$times): void {
            $times++ !== 0 ?: $this->set(self::$tenantBUuid, 'suspended');
        });
        $review = $this->services()->reviews(hidden: $this->services()->hidden($searches))
            ->replace($this->upload(), self::ADA, $name);
        self::assertSame([2, 1], [$times, $review->disappears?->totals['seen']]);
        self::assertCount(1, $review->toArray()['notices']);
    }

    /** Over the API: rows of the other workspace have its name, and no link, which would open this one's. */
    public function testARowSaysWhichWorkspaceItIsIn(): void
    {
        $name = $this->inUseByBoth('restore');
        $may = ['templates.manage', 'content.view', 'tenancy.access_any'];
        $operator = $this->member('loss-operator', $may);
        $review = $this->said(200, $operator, 'POST', "/themes/{$name}/restore/review")['review'];
        $rows = $review['disappears']['rows'];
        usort($rows, static fn (array $a, array $b): int => (string) $a['workspace'] <=> (string) $b['workspace']);
        self::assertSame(
            [[null, 'Footer', '/regions'], ['Tenant B', 'Footer', null]],
            array_map(static fn (array $row): array => [$row['workspace'], $row['title'], $row['link']], $rows),
        );
        $said = (string) json_encode($review['disappears']);
        self::assertStringNotContainsString(self::$tenantBUuid, $said);

        $body = ['review' => $review['token'], 'live' => true];
        $said = $this->said(409, $operator, 'POST', "/themes/{$name}/restore", $body);
        self::assertSame('CONTENT_WOULD_DISAPPEAR', $said['code']);
        $body = ['review' => $said['review']['token'], 'hide_blocks' => $said['loss']['search']] + $body;
        self::assertSame($name, $this->said(200, $operator, 'POST', "/themes/{$name}/restore", $body)['theme']);
    }

    /** A key of one workspace cannot read what another would lose, so it can confirm nothing about it. */
    public function testAKeyOfOneWorkspaceIsToldWhereToDoIt(): void
    {
        $name = $this->inUseByBoth('restore');
        $operator = $this->member('loss-key', ['templates.manage', 'tenancy.access_any'], true);
        $said = $this->said(422, $operator, 'POST', "/themes/{$name}/restore/review");
        self::assertSame('invalid', $said['reason']);
        self::assertStringContainsString('a key that belongs to no workspace', $said['message']);
        self::assertStringContainsString('php glueful render:theme:restore', $said['message']);
    }

    public function testATerminalPrintsThePlacesOfEveryWorkspace(): void
    {
        $name = $this->inUseByBoth('restore');
        $this->nextRequest();
        $tester = new CommandTester($this->container()->get(ThemeRestoreCommand::class));
        $input = ['name' => $name, '--live' => true, '--yes' => true, '--hide-blocks' => true];
        self::assertSame(0, $tester->execute($input, ['interactive' => false]), $tester->getDisplay());
        foreach (['A', 'B'] as $one) {
            self::assertStringContainsString("\n  Footer in \"Tenant {$one}\": Card\n", $tester->getDisplay());
        }
        self::assertSame('older', $this->homeOf($name));
    }

    /** Its rows are gone from the list, and only the numbers still have them. */
    public function testATerminalConfirmsNoPlaceThatItCouldNotPrint(): void
    {
        $name = $this->inUseByBoth('restore');
        $this->nextRequest();
        $pages = 0;
        $hidden = $this->services()->hidden($this->searching(function (string $what) use (&$pages): void {
            // After the numbers were read, and before the titles are.
            $what !== 'find' || ++$pages !== 1 ?: $this->set(self::$tenantBUuid, 'suspended');
        }));
        $command = new ThemeRestoreCommand(
            fn (): ThemeReviews => $this->services()->reviews(hidden: $hidden),
            function (): ThemeChanges {
                $this->set(self::$tenantBUuid, 'active'); // so that nothing else is in the way
                return $this->services()->changes();
            },
            $this->themesDir(),
        );
        $tester = new CommandTester($command);
        $input = ['name' => $name, '--live' => true, '--yes' => true, '--hide-blocks' => true];
        self::assertSame(1, $tester->execute($input, ['interactive' => false]), $tester->getDisplay());
        self::assertStringNotContainsString('Footer in "Tenant B"', $tester->getDisplay());
        self::assertStringContainsString('could not be listed', $tester->getDisplay());
        self::assertSame('old', $this->homeOf($name));
    }

    /** However many others the review has, and wherever it stands among them. */
    public function testTheOneThatIsNotActiveIsNamedAmongHundreds(): void
    {
        $name = $this->inUseByBoth('replace');
        $this->set(self::$tenantBUuid, 'suspended');
        $db = $this->connection()->getPDO();
        try {
            $db->exec("INSERT INTO tenants (uuid, name, slug, status, created_at, updated_at)"
                . " SELECT 'many' || lpad(i::text, 8, '0'), 'Many ' || i, 'many-' || i, 'active', '2001-01-01',"
                . " '2001-01-01' FROM generate_series(1, 501) i");
            $db->exec("INSERT INTO settings (tenant_uuid, key, value)"
                . " SELECT uuid, 'theme', '{$name}' FROM tenants WHERE uuid LIKE 'many%'");
            $this->nextRequest();
            $review = $this->reviewOfHiding('replace', $name);
            self::assertCount(1, $review->toArray()['notices']);
            self::assertStringContainsString('"Tenant B" is not active now', $review->toArray()['notices'][0]);
            $said = implode(' ', $this->services()->reviews()->delete($name, self::ADA)->toArray()['notices']);
            self::assertStringContainsString('"Tenant B" is not active now', $said);
        } finally {
            $db->exec("DELETE FROM settings WHERE tenant_uuid LIKE 'many%'");
            $db->exec("DELETE FROM tenants WHERE uuid LIKE 'many%'");
        }
    }

    private function inUseByBoth(string $action): string
    {
        $name = match ($action) {
            'replace' => $this->copiedByHand('old', self::CARD),
            'restore' => $this->copiedByHand('older'),
            default => $this->free(),
        };
        $action !== 'restore' ?: $this->replaceWith($name, 'old', self::CARD);
        $this->inEach(function () use ($action, $name): void {
            if ($action === 'install' || $action === 'duplicate') {
                $this->edit('default', 'blocks/lostcard.twig', 'card');
            }
            $this->choose($name);
        });
        $this->nextRequest();
        return $name;
    }

    private function inEach(\Closure $do): void
    {
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
            $this->runAsTenant($tenant, $do);
        }
    }

    /** As somebody else does it, whatever this connection is in the middle of. */
    private function set(string $tenant, string $status): void
    {
        (new Connection())->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$status, $tenant]);
    }

    /**
     * @param list<string> $permissions
     * @return array{uuid: string, headers: array<string,string>} who asks from workspace A
     */
    private function member(string $role, array $permissions, bool $isOfA = false): array
    {
        $this->alwaysSent = ['HTTP_X_TENANT_ID' => self::$tenantAUuid];
        return $this->runAsSystem(function () use ($role, $permissions, $isOfA): array {
            $who = $this->signIn($role, $permissions);
            $now = gmdate('Y-m-d H:i:s');
            foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
                $this->connection()->table('tenant_memberships')->insert([
                    'uuid' => Utils::generateNanoID(12), 'tenant_uuid' => $tenant, 'user_uuid' => $who['uuid'],
                    'role' => 'admin', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            if ($isOfA) {
                $who['headers']['HTTP_X_API_KEY'] = (string) ApiKeyService::create($this->appContext(), [
                    'user_uuid' => $who['uuid'], 'name' => $role, 'scopes' => ['*'],
                    'binding' => new Binding('tenant', self::$tenantAUuid),
                ])['plain'];
            }
            return $who;
        });
    }
}
