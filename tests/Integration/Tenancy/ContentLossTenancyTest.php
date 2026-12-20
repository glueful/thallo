<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Extensions\Tenancy\Context\TenantContext;
use Glueful\Extensions\Tenancy\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Authorization\PermissionRequirementAuthority;
use Thallo\Contracts\Layouts\LayoutSurfaceRegistry;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentWouldDisappear;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Loss\DbContentLossTitles;
use Thallo\Core\Content\Blocks\Loss\LossWorkspaces;
use Thallo\Core\Content\Http\Controllers\ContentLossController;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Services\PublishService;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\UndrawnBlocksCheck;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * What a change of theme would hide, with workspaces on. Opt-in, like every retrofit suite:
 * THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ContentLossTenancyTest extends RetrofittedTenantTestCase
{
    use ThemeFolders;

    private const USER = 'user00000001';

    /** @var array<string,string> workspace => its page */
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([self::$tenantAUuid => 'Page of A', self::$tenantBUuid => 'Page of B'] as $workspace => $title) {
            $this->pages[$workspace] = $this->runAsTenant($workspace, fn (): string => $this->page($title));
        }
    }

    protected function tearDown(): void
    {
        $this->removeThemes();
        parent::tearDown();
    }

    public function testASearchStaysInTheWorkspaceItWasStartedIn(): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $searches = $this->container()->get(ContentLossSearch::class);
        $lost = ['' => ['lostcard']];
        $start = static fn (): ContentLoss => $searches->start(self::USER, 'a theme', $lost, 0.0);
        $loss = $this->runAsTenant($a, $start);
        self::assertFalse($loss->complete);

        for ($i = 0; !$loss->complete && $i < 20; $i++) {
            $goOn = static fn (): ?ContentLoss => $searches->resume($loss->search, self::USER, 0.0);
            $loss = $this->runAsTenant($i % 2 === 0 ? $b : $a, $goOn);
        }

        self::assertTrue($loss->complete);
        self::assertEqualsCanonicalizing([$this->pages[$a], 'footer'], array_column(
            array_filter($loss->rows, static fn (array $row): bool => $row['seen']),
            'id',
        ));
        self::assertSame([$a], array_values(array_unique(array_column($loss->rows, 'workspace'))));
        $confirm = static fn () => $searches->assertConfirmed($loss->search, true, self::USER, 'a theme', $lost);
        $this->runAsTenant($a, $confirm);
        $this->expectException(ContentWouldDisappear::class);
        $this->runAsTenant($b, $confirm);
    }

    public function testOneSearchOfSeveralWorkspacesTellsOnlyWhatMayBeRead(): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $searches = $this->container()->get(ContentLossSearch::class);
        $lost = [$a => ['lostcard'], $b => ['lostcard']];
        $loss = $searches->start(self::USER, 'the files of a theme', $lost);
        self::assertTrue($loss->complete);
        self::assertSame(['seen' => 4, 'drafts' => 2, 'saved_sections' => 0], $loss->totals);

        $workspaces = $this->container()->get(LossWorkspaces::class);
        $onlyInA = new class ($workspaces, $a) implements PermissionRequirementAuthority {
            public function __construct(private readonly LossWorkspaces $workspaces, private readonly string $only)
            {
            }

            public function allows(Request $request, array $requirements): bool
            {
                return $requirements === ['content.view'] && $this->workspaces->here() === $this->only;
            }
        };
        $titles = new DbContentLossTitles(
            $this->connection(),
            $onlyInA,
            $this->container()->get(LayoutSurfaceRegistry::class),
            $workspaces,
        );
        $answer = $titles->for($loss, Request::create('/'))->toArray();
        self::assertSame([3, 3], [count($answer['rows']), $answer['rows_hidden']]);
        self::assertSame($loss->totals, $answer['totals']);
        // All that is hidden is counted, whichever of the places were asked for.
        $page = $searches->find($loss->search, self::USER, 0, 1);
        self::assertSame(3, $titles->for($page, Request::create('/'))->toArray()['rows_hidden']);
        $said = (string) json_encode($answer);
        self::assertStringNotContainsString($this->pages[$b], $said);
        self::assertStringContainsString('Page of A', $said);
        self::assertStringNotContainsString('Page of B', $said);
        self::assertStringNotContainsString($a, $said, 'nor which workspace it is');

        // What another one publishes makes the list of all of them untrue.
        $this->runAsTenant($b, fn (): string => $this->publish('Another of B'));
        $this->expectException(ContentWouldDisappear::class);
        $searches->assertConfirmed($loss->search, true, self::USER, 'the files of a theme', $lost);
    }

    /** Everybody who publishes waits for it, so three workspaces take no more statements than two. */
    public function testWhatIsConfirmedIsComparedForAllWorkspacesAtOnce(): void
    {
        $this->runAsTenant(self::$defaultTenantUuid, fn (): string => $this->page('Page of the first'));
        $searches = $this->container()->get(ContentLossSearch::class);
        $pdo = $this->connection()->getPDO();
        $count = function (array $workspaces) use ($searches, $pdo): int {
            $lost = array_fill_keys($workspaces, ['lostcard']);
            $loss = $searches->start(self::USER, 'the files of a theme', $lost);
            self::assertSame(2 * count($workspaces), $loss->totals['seen']);
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
            try {
                $before = CountingPdoStatement::$count;
                $searches->assertConfirmed($loss->search, true, self::USER, 'the files of a theme', $lost);
                return CountingPdoStatement::$count - $before;
            } finally {
                $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
            }
        };
        $two = $count([self::$tenantAUuid, self::$tenantBUuid]);
        self::assertGreaterThan(0, $two);
        self::assertSame($two, $count([self::$tenantAUuid, self::$tenantBUuid, self::$defaultTenantUuid]));
    }

    /** @return array<string,array{string}> */
    public static function reasons(): array
    {
        return ['it is suspended' => ['suspended'], 'the key is for another one' => ['pinned'],
            'the site had none then' => ['none']];
    }

    #[DataProvider('reasons')]
    public function testASearchOfAWorkspaceOutOfReachIsNotFound(string $reason): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $searches = $this->container()->get(ContentLossSearch::class);
        $search = $searches->start(self::USER, 'a theme', [$b => ['lostcard']], 0.0)->search;
        if ($reason === 'suspended') {
            $this->connection()->getPDO()->prepare("UPDATE tenants SET status = 'suspended' WHERE uuid = ?")
                ->execute([$b]);
        } elseif ($reason === 'none') {
            $this->connection()->getPDO()->prepare('UPDATE block_searches SET state = replace(state::text, ?, ?)::json'
                . ' WHERE uuid = ?')->execute(["\"{$b}\":", '"":', $search]);
        }
        $request = Request::create('/');
        $request->attributes->set('user', ['uuid' => self::USER]);
        $api = $this->container()->get(ContentLossController::class);
        $context = $this->appContext();
        try {
            $answers = $this->runAsTenant($a, function () use ($api, $request, $search, $reason, $context, $a): array {
                if ($reason === 'pinned') {
                    (new TenantContext($context))->pin(Tenant::query($context)->where('uuid', $a)->first(), 'api_key');
                }
                return [$api->show($request, $search), $api->advance($request, $search),
                    $api->show($request, 'nothing00000')];
            });
        } finally {
            (new TenantContext($context))->release();
            $this->connection()->getPDO()->exec("UPDATE tenants SET status = 'active'");
        }
        $bodies = [];
        foreach ($answers as $answer) {
            self::assertSame(404, $answer->getStatusCode());
            $body = json_decode((string) $answer->getContent(), true);
            unset($body['error']['timestamp'], $body['error']['request_id']);
            $bodies[] = $body;
        }
        self::assertSame([$bodies[2], $bodies[2]], [$bodies[0], $bodies[1]]);
    }

    /** Each by its own theme, block types and content; a suspended one cannot be read, and is named. */
    public function testDoctorCountsTheBlocksOfEachWorkspaceThatTheThemeCannotShow(): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $names = $this->connection()->table('tenants')->get();
        $names = array_column($names, 'name', 'uuid');
        $check = $this->container()->get(UndrawnBlocksCheck::class);

        $said = $check->run();
        self::assertSame(Check::WARN, $said->status);
        self::assertStringContainsString("{$names[$a]}: 2 places (", $said->message);
        self::assertStringContainsString("{$names[$b]}: 2 places (", $said->message);
        self::assertStringNotContainsString('Not looked at', $said->message);

        self::assertSame(200, $this->choose($a, $this->theme(['templates/blocks/lostcard.twig' => 'card']))
            ->getStatusCode());
        $this->connection()->getPDO()->prepare("UPDATE tenants SET status = 'suspended' WHERE uuid = ?")
            ->execute([$b]);
        try {
            $said = $check->run();
        } finally {
            $this->connection()->getPDO()->exec("UPDATE tenants SET status = 'active'");
        }
        self::assertSame(Check::OK, $said->status, $said->message);
        self::assertStringContainsString(
            "Not looked at, because suspended or in the trash: {$names[$b]}.",
            $said->message,
        );
    }

    public function testAThemeIsChosenAndConfirmedForOneWorkspace(): void
    {
        $draws = $this->theme(['templates/blocks/lostcard.twig' => 'card']);
        $hides = $this->theme();
        foreach (array_keys($this->pages) as $workspace) {
            self::assertSame(200, $this->choose($workspace, $draws)->getStatusCode());
        }

        $asked = $this->choose(self::$tenantAUuid, $hides);
        self::assertSame(409, $asked->getStatusCode());
        $search = self::searchIn($asked);

        $other = $this->choose(self::$tenantBUuid, $hides, $search);
        self::assertSame(409, $other->getStatusCode());
        self::assertNotSame($search, self::searchIn($other));
        $confirmed = $this->choose(self::$tenantAUuid, $hides, $search);
        self::assertSame(200, $confirmed->getStatusCode(), (string) $confirmed->getContent());
        self::assertSame([$hides, $draws], array_map(
            fn (string $workspace): ?string => $this->runAsTenant($workspace, fn (): ?string => $this->connection()
                ->table('settings')->where(['key' => 'theme'])->first()['value'] ?? null),
            [self::$tenantAUuid, self::$tenantBUuid],
        ));
    }

    private function choose(string $workspace, string $theme, ?string $search = null): Response
    {
        $request = Request::create('/');
        $request->attributes->set('user', ['uuid' => self::USER]);
        return $this->runAsTenant($workspace, function () use ($theme, $search, $request): Response {
            $this->container()->get(SettingsStore::class)->clearCache();
            return $this->container()->get(GeneralSettingsController::class)
                ->update(new UpdateGeneralSettingsData(theme: $theme, hide_blocks: $search), $request);
        });
    }

    private static function searchIn(Response $answer): string
    {
        return json_decode((string) $answer->getContent(), true)['error']['details']['loss']['search'];
    }

    /** @return string a published page with the block, whose draft is still there; the footer has it too */
    private function page(string $title): string
    {
        $this->container()->get(BlockTypeRepository::class)->create(['slug' => 'lostcard', 'label' => 'Card',
            'schema' => [['name' => 'title', 'type' => 'string']]]);
        $this->container()->get(ContentTypeRepository::class)->create([
            'slug' => 'lost', 'name' => 'Lost', 'public_delivery' => true,
            'schema' => [['name' => 'title', 'type' => 'string'], ['name' => 'body', 'type' => 'blocks']],
        ]);
        $this->container()->get(RegionRepository::class)->save('footer', [self::card()], [], null);
        return $this->publish($title);
    }

    private function publish(string $title): string
    {
        $type = (string) $this->container()->get(ContentTypeRepository::class)->findBySlug('lost')['uuid'];
        $entries = $this->container()->get(EntryRepository::class);
        $entry = $entries->createEntry($type, 'en', 1, self::USER);
        $entries->saveDraft($entry, 'en', ['title' => $title, 'body' => [self::card()]], 1, 0, self::USER);
        $this->container()->get(PublishService::class)->publish($entry, 'en', self::USER);
        return $entry;
    }

    /** @return array<string,mixed> */
    private static function card(): array
    {
        return ['id' => 'card00000001', 'type' => 'lostcard', 'data' => ['title' => 'Hi'], 'settings' => []];
    }
}
