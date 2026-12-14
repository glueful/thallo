<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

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
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Services\PublishService;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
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
        $said = (string) json_encode($titles->for($loss, Request::create('/'))->toArray());
        self::assertStringContainsString('Page of A', $said);
        self::assertStringNotContainsString('Page of B', $said);
        self::assertStringNotContainsString($a, $said, 'nor which workspace it is');

        // What another one publishes makes the list of all of them untrue.
        $this->runAsTenant($b, fn (): string => $this->publish('Another of B'));
        $this->expectException(ContentWouldDisappear::class);
        $searches->assertConfirmed($loss->search, true, self::USER, 'the files of a theme', $lost);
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
