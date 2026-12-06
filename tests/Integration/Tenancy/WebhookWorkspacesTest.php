<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Api\Webhooks\Jobs\DeliverWebhookJob;
use Glueful\Api\Webhooks\Webhook;
use Glueful\Api\Webhooks\WebhookDelivery;
use Glueful\Api\Webhooks\WebhookDispatcher;
use Glueful\Api\Webhooks\WebhookSubscription;
use Glueful\Application;
use Glueful\Auth\AuthenticationService;
use Glueful\Bindings\Binding;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Tenancy\Credentials\TenantCredentials;
use Glueful\Helpers\Utils;
use Glueful\Http\Client;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * Webhook subscriptions per workspace (glueful/framework 1.97 bindings, enforced by glueful/tenancy
 * 2.3), on a real two-workspace install.
 *
 * Routing: an event raised in a workspace reaches that workspace's subscriptions and the unbound
 * ones, never another workspace's; an event raised in no workspace reaches unbound ones only. Proven
 * through a request authenticated by a workspace-bound key, through consecutive workspace jobs in one
 * process, and through delivery: each delivery, and its retry after the workspace context has ended,
 * goes to its own subscription's URL.
 *
 * Admin API (/v1/admin/webhooks): a workspace is chosen with `workspace_uuid`, never a raw
 * `binding`; it needs tenancy.manage and an active workspace; both create paths keep the framework's
 * URL/events checks and one-time secret; list filters all / unbound / one workspace and reports a
 * deleted workspace as deleted; PATCH cannot change or remove a binding.
 */
final class WebhookWorkspacesTest extends RetrofittedTenantTestCase
{
    private const URL_A = 'https://93.184.216.34/hooks/a';
    private const URL_B = 'https://93.184.216.35/hooks/b';
    private const URL_ALL = 'https://93.184.216.36/hooks/all';
    private const BASE = '/v1/admin/webhooks/subscriptions';

    /** @var list<string> */
    private array $users = [];

    /** The admin's webhook routes are bound to the selected workspace, as on a multi-workspace site. */
    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->armFullResolution();
    }

    /** @var list<string> request URLs the mocked HTTP client saw */
    private array $sent = [];

    protected function tearDown(): void
    {
        $this->runAsSystem(function (): void {
            $db = $this->connection();
            $db->getPDO()->exec('DELETE FROM webhook_deliveries');
            $db->getPDO()->exec('DELETE FROM webhook_subscriptions');
            $db->getPDO()->exec("DELETE FROM queue_jobs WHERE queue = 'webhooks'");
            foreach ($this->users as $uuid) {
                $db->table('api_keys')->where('user_uuid', '=', $uuid)->delete();
                $db->table('tenant_memberships')->where('user_uuid', '=', $uuid)->delete();
                $db->table('user_permissions')->where('user_uuid', '=', $uuid)->delete();
                $db->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
                $db->table('users')->where('uuid', '=', $uuid)->delete();
            }
        });
        $this->users = [];
        $this->sent = [];
        parent::tearDown();
    }

    // ---- routing -----------------------------------------------------------------------------

    public function testAnEntryCreatedThroughAWorkspaceBoundKeyReachesThatWorkspaceOnly(): void
    {
        [$a, $b, $all] = $this->subscribeAll();
        $this->runAsTenant(self::$tenantAUuid, fn () => (new ContentTypeRepository($this->connection()))->create([
            'slug' => 'hookpost', 'name' => 'Hook post',
            'schema' => [['name' => 'title', 'type' => 'string']],
        ]));
        $key = (string) (new TenantCredentials())->issueApiKey(
            $this->appContext(),
            self::$tenantAUuid,
            'user00000001',
            'webhook-routing',
            ['*'],
        )['plain'];

        $response = $this->send($this->request('POST', '/v1/admin/entries', $key, ['content_type' => 'hookpost']));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(
            [$a->id, $all->id],
            $this->subscriptionIdsFor($this->deliveriesFor('entry.created')),
        );
        self::assertNotContains($b->id, $this->subscriptionIdsFor($this->deliveriesFor('entry.created')));
    }

    public function testConsecutiveWorkspaceJobsInOneProcessStayInTheirWorkspace(): void
    {
        [$a, $b, $all] = $this->subscribeAll();
        $dispatcher = $this->container()->get(WebhookDispatcher::class);

        $fromA = $this->runAsTenant(self::$tenantAUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 1]));
        $fromB = $this->runAsTenant(self::$tenantBUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 2]));
        $fromAAgain = $this->runAsTenant(
            self::$tenantAUuid,
            fn () => $dispatcher->dispatch('entry.published', ['n' => 3]),
        );

        self::assertSame([$a->id, $all->id], $this->subscriptionIdsFor($fromA));
        self::assertSame([$b->id, $all->id], $this->subscriptionIdsFor($fromB));
        self::assertSame([$a->id, $all->id], $this->subscriptionIdsFor($fromAAgain));
    }

    public function testAnEventRaisedInNoWorkspaceReachesUnboundSubscriptionsOnly(): void
    {
        [, , $all] = $this->subscribeAll();
        $dispatcher = $this->container()->get(WebhookDispatcher::class);

        $outside = $this->runAsSystem(fn () => $dispatcher->dispatch('entry.published', ['n' => 1]));

        self::assertSame([$all->id], $this->subscriptionIdsFor($outside));
    }

    public function testDeliveriesAndRetriesGoToTheirOwnSubscriptionsUrlAfterTheWorkspaceContextEnds(): void
    {
        [$a, $b, $all] = $this->subscribeAll();
        $dispatcher = $this->container()->get(WebhookDispatcher::class);
        $fromA = $this->runAsTenant(self::$tenantAUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 1]));
        $fromB = $this->runAsTenant(self::$tenantBUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 2]));
        $byId = static fn (array $deliveries, int $subscriptionId): WebhookDelivery => array_values(array_filter(
            $deliveries,
            static fn (WebhookDelivery $d): bool => (int) $d->subscription_id === $subscriptionId,
        ))[0];

        // The worker runs outside any workspace, A's job failing once, as a later job would.
        $deliveryA = $byId($fromA, (int) $a->id);
        $this->deliver($deliveryA, 500);
        self::assertSame(WebhookDelivery::STATUS_RETRYING, $this->reload($deliveryA)->status);
        $this->deliver($deliveryA, 200);
        $this->deliver($byId($fromB, (int) $b->id), 200);
        $this->deliver($byId($fromA, (int) $all->id), 200);

        self::assertSame([self::URL_A, self::URL_A, self::URL_B, self::URL_ALL], $this->sent);
        self::assertSame(WebhookDelivery::STATUS_DELIVERED, $this->reload($deliveryA)->status);
    }

    // ---- admin API ---------------------------------------------------------------------------

    public function testCreatingWithoutAWorkspaceMakesAnUnboundSubscriptionWithItsSecretOnce(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));

        $created = $this->call('POST', self::BASE, $key, ['url' => self::URL_ALL, 'events' => ['entry.*']]);

        self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $data = $this->data($created);
        self::assertNull($data['binding']);
        self::assertIsString($data['secret']);
        $shown = $this->data($this->call('GET', self::BASE . '/' . $data['uuid'], $key));
        self::assertNull($shown['binding']);
        self::assertNull($shown['workspace']);
        self::assertArrayNotHasKey('secret', $shown);
    }

    public function testCreatingForAWorkspaceBindsItAndShowsTheWorkspace(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));

        $created = $this->call('POST', self::BASE, $key, [
            'url' => self::URL_A, 'events' => ['entry.*'], 'workspace_uuid' => self::$tenantAUuid,
        ]);

        self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $data = $this->data($created);
        self::assertSame(['type' => 'tenant', 'id' => self::$tenantAUuid], $data['binding']);
        self::assertIsString($data['secret']);
        $shown = $this->data($this->call('GET', self::BASE . '/' . $data['uuid'], $key));
        self::assertSame(
            ['uuid' => self::$tenantAUuid, 'name' => 'Tenant A', 'status' => 'active'],
            $shown['workspace'],
        );
        self::assertArrayNotHasKey('secret', $shown);
    }

    public function testARawBindingIsRefused(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));

        $response = $this->call('POST', self::BASE, $key, [
            'url' => self::URL_A, 'events' => ['entry.*'],
            'binding' => ['type' => 'tenant', 'id' => self::$tenantAUuid],
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertArrayHasKey('binding', $this->errors($response));
        self::assertSame(0, $this->subscriptionCount());
    }

    public function testAnAdministratorWorksOnlyWithTheirWorkspacesWebhooks(): void
    {
        $admin = $this->makeUser('administrator');
        $this->membership(self::$tenantAUuid, $admin);
        $key = $this->keyFor($admin);
        [$a, $b, $all] = $this->subscribeAll();

        $listed = fn (string $query): array => array_map(
            static fn (array $row): string => (string) $row['uuid'],
            $this->data($this->call('GET', self::BASE . $query, $key))['subscriptions'],
        );
        self::assertSame([$a->uuid], $listed(''));
        self::assertSame([$a->uuid], $listed('?workspace=none'), 'the filter cannot widen the scope');
        self::assertSame([$a->uuid], $listed('?workspace=' . self::$tenantBUuid));
        self::assertSame(200, $this->call('GET', self::BASE . '/' . $a->uuid, $key)->getStatusCode());

        foreach ([$b, $all] as $other) {
            $base = self::BASE . '/' . $other->uuid;
            foreach (
                [
                    ['GET', $base, null], ['GET', $base . '/stats', null],
                    ['PATCH', $base, ['is_active' => false]], ['POST', $base . '/rotate-secret', null],
                    ['POST', $base . '/test', null], ['DELETE', $base, null],
                ] as [$method, $path, $body]
            ) {
                self::assertSame(404, $this->call($method, $path, $key, $body)->getStatusCode(), "$method $path");
            }
        }
        self::assertSame(3, $this->subscriptionCount(), 'nothing outside the workspace was deleted');

        // Another workspace can't be picked: not a member (admin_tenant_binding), nor named in a body.
        self::assertSame(403, $this->call('GET', self::BASE, $key, null, self::$tenantBUuid)->getStatusCode());
        $named = $this->call('POST', self::BASE, $key, [
            'url' => self::URL_B, 'events' => ['entry.*'], 'workspace_uuid' => self::$tenantBUuid,
        ]);
        self::assertSame(403, $named->getStatusCode(), (string) $named->getContent());
    }

    public function testAWebhookAnAdministratorCreatesBelongsToTheirWorkspace(): void
    {
        $admin = $this->makeUser('administrator');
        $this->membership(self::$tenantAUuid, $admin);
        $key = $this->keyFor($admin);

        $created = $this->call('POST', self::BASE, $key, ['url' => self::URL_A, 'events' => ['entry.*']]);

        self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $data = $this->data($created);
        self::assertSame(['type' => 'tenant', 'id' => self::$tenantAUuid], $data['binding']);
        self::assertIsString($data['secret']);
    }

    public function testAnAdministratorSeesOnlyTheirWorkspacesDeliveries(): void
    {
        $admin = $this->makeUser('administrator');
        $this->membership(self::$tenantAUuid, $admin);
        $key = $this->keyFor($admin);
        [$a, $b] = $this->subscribeAll();
        $dispatcher = $this->container()->get(WebhookDispatcher::class);
        $this->runAsTenant(self::$tenantAUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 1]));
        $this->runAsTenant(self::$tenantBUuid, fn () => $dispatcher->dispatch('entry.published', ['n' => 2]));
        $bySubscription = [];
        foreach ($this->deliveriesFor('entry.published') as $delivery) {
            $bySubscription[(int) $delivery->subscription_id][] = (string) $delivery->uuid;
        }

        $listed = fn (string $query): array => array_map(
            static fn (array $row): string => (string) $row['uuid'],
            $this->data($this->call('GET', '/v1/admin/webhooks/deliveries' . $query, $key))['deliveries'],
        );
        self::assertSame($bySubscription[(int) $a->id], $listed(''));
        self::assertSame([], $listed('?subscription=' . $b->uuid));

        $theirs = $bySubscription[(int) $a->id][0];
        $others = $bySubscription[(int) $b->id][0];
        self::assertSame(200, $this->call('GET', '/v1/admin/webhooks/deliveries/' . $theirs, $key)->getStatusCode());
        self::assertSame(404, $this->call('GET', '/v1/admin/webhooks/deliveries/' . $others, $key)->getStatusCode());
        self::assertSame(
            404,
            $this->call('POST', '/v1/admin/webhooks/deliveries/' . $others . '/retry', $key)->getStatusCode(),
        );

        // A superuser still sees every workspace's deliveries.
        $super = $this->keyFor($this->makeUser('superuser'));
        $all = $this->data($this->call('GET', '/v1/admin/webhooks/deliveries', $super))['deliveries'];
        self::assertCount(count($bySubscription, COUNT_RECURSIVE) - count($bySubscription), $all);
    }

    public function testAdministratorsHoldTheWebhookPermissionsButNotSystemConfig(): void
    {
        $admin = $this->makeUser('administrator');
        $permissions = \Glueful\Permissions\PermissionManager::getInstance(null, $this->appContext());

        self::assertTrue($permissions->can($admin, 'webhooks.view', 'system'));
        self::assertTrue($permissions->can($admin, 'webhooks.manage', 'system'));
        // system.config still guards the framework's extension manager.
        self::assertFalse($permissions->can($admin, 'system.config.edit', 'system'));
        self::assertFalse($permissions->can($admin, 'system.config', 'system'));
    }

    public function testAPlainWorkspaceMemberCannotReachTheWebhooks(): void
    {
        $editor = $this->makeUser('editor');
        $this->membership(self::$tenantAUuid, $editor, 'member');
        $key = $this->keyFor($editor);

        self::assertContains($this->call('GET', self::BASE, $key)->getStatusCode(), [401, 403]);
        self::assertContains(
            $this->call('POST', self::BASE, $key, ['url' => self::URL_A, 'events' => ['entry.*']])->getStatusCode(),
            [401, 403],
        );
        self::assertSame(0, $this->subscriptionCount());
    }

    public function testAnUnknownOrInactiveWorkspaceIsAFieldError(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));
        $unknown = $this->call('POST', self::BASE, $key, [
            'url' => self::URL_A, 'events' => ['entry.*'], 'workspace_uuid' => 'nosuchworksp',
        ]);

        $this->setTenantStatus(self::$tenantBUuid, 'suspended');
        try {
            $inactive = $this->call('POST', self::BASE, $key, [
                'url' => self::URL_B, 'events' => ['entry.*'], 'workspace_uuid' => self::$tenantBUuid,
            ]);
        } finally {
            $this->setTenantStatus(self::$tenantBUuid, 'active');
        }

        foreach ([$unknown, $inactive] as $response) {
            self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
            self::assertArrayHasKey('workspace_uuid', $this->errors($response));
        }
        self::assertSame(0, $this->subscriptionCount());
    }

    public function testTheFrameworksUrlAndEventChecksApplyWithAWorkspace(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));
        $ws = ['workspace_uuid' => self::$tenantAUuid];

        self::assertSame(400, $this->call('POST', self::BASE, $key, ['url' => 'not a url', 'events' => ['*']] + $ws)
            ->getStatusCode());
        self::assertSame(400, $this->call('POST', self::BASE, $key, ['url' => self::URL_A, 'events' => []] + $ws)
            ->getStatusCode());
        self::assertSame(0, $this->subscriptionCount());
    }

    public function testTheListFiltersAllUnboundAndOneWorkspaceAndReportsADeletedWorkspace(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));
        [$a, $b, $all] = $this->subscribeAll();
        // A workspace deleted after a webhook was bound to it: binding to a missing workspace is
        // refused, so bind to a live one and point the stored row at an id with no workspace.
        $gone = $this->runAsSystem(fn () => Webhook::subscribe(
            ['entry.*'],
            'https://93.184.216.37/hooks/gone',
            [],
            new Binding('tenant', self::$tenantBUuid),
        ));
        $this->connection()->table('webhook_subscriptions')
            ->where('uuid', '=', $gone->uuid)
            ->update(['binding_id' => 'deletedwsxyz']);

        $uuids = fn (string $query): array => array_map(
            static fn (array $row): string => (string) $row['uuid'],
            $this->data($this->call('GET', self::BASE . $query, $key))['subscriptions'],
        );

        self::assertSame([$a->uuid, $b->uuid, $all->uuid, $gone->uuid], $uuids(''));
        self::assertSame([$all->uuid], $uuids('?workspace=none'));
        self::assertSame([$a->uuid], $uuids('?workspace=' . self::$tenantAUuid));

        $rows = $this->data($this->call('GET', self::BASE, $key))['subscriptions'];
        $goneRow = array_values(array_filter($rows, static fn (array $r): bool => $r['uuid'] === $gone->uuid))[0];
        self::assertSame(['type' => 'tenant', 'id' => 'deletedwsxyz'], $goneRow['binding']);
        self::assertSame(['uuid' => 'deletedwsxyz', 'name' => null, 'status' => 'deleted'], $goneRow['workspace']);
    }

    public function testPatchCannotChangeOrRemoveABinding(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));
        [$a] = $this->subscribeAll();

        foreach ([['type' => 'tenant', 'id' => self::$tenantBUuid], null] as $binding) {
            $response = $this->call('PATCH', self::BASE . '/' . $a->uuid, $key, ['binding' => $binding]);
            self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        }
        $shown = $this->data($this->call('GET', self::BASE . '/' . $a->uuid, $key));
        self::assertSame(['type' => 'tenant', 'id' => self::$tenantAUuid], $shown['binding']);
    }

    // ---- helpers -----------------------------------------------------------------------------

    /** @return array{0: WebhookSubscription, 1: WebhookSubscription, 2: WebhookSubscription} */
    private function subscribeAll(): array
    {
        return $this->runAsSystem(function (): array {
            Webhook::setContext($this->appContext());
            return [
                Webhook::subscribe(['entry.*'], self::URL_A, [], new Binding('tenant', self::$tenantAUuid)),
                Webhook::subscribe(['entry.*'], self::URL_B, [], new Binding('tenant', self::$tenantBUuid)),
                Webhook::subscribe(['entry.*'], self::URL_ALL),
            ];
        });
    }

    /**
     * @param array<mixed> $deliveries
     * @return list<int>
     */
    private function subscriptionIdsFor(array $deliveries): array
    {
        $ids = array_map(static fn (WebhookDelivery $d): int => (int) $d->subscription_id, $deliveries);
        sort($ids);

        return $ids;
    }

    /** @return list<WebhookDelivery> */
    private function deliveriesFor(string $event): array
    {
        return $this->runAsSystem(fn (): array => array_values(array_filter(
            iterator_to_array(WebhookDelivery::query($this->appContext())->where('event', $event)->get()),
            static fn (mixed $d): bool => $d instanceof WebhookDelivery,
        )));
    }

    private function reload(WebhookDelivery $delivery): WebhookDelivery
    {
        $fresh = WebhookDelivery::query($this->appContext())->find($delivery->id);
        self::assertInstanceOf(WebhookDelivery::class, $fresh);

        return $fresh;
    }

    /** Runs the delivery job as a worker would (no workspace context), answering `$status`. */
    private function deliver(WebhookDelivery $delivery, int $status): void
    {
        $client = new Client(
            new MockHttpClient(function (string $method, string $url) use ($status): MockResponse {
                $this->sent[] = $url;
                return new MockResponse('ok', ['http_code' => $status]);
            }),
            new \Psr\Log\NullLogger(),
            $this->appContext(),
        );
        $job = new class (['delivery_id' => $delivery->id], $this->appContext()) extends DeliverWebhookJob {
            public ?Client $client = null;

            protected function createClient(): Client
            {
                return $this->client ?? parent::createClient();
            }

            public function release(int $delay = 0): void
            {
                // The queue would run the job again; the test does that itself.
            }
        };
        $job->client = $client;
        $job->handle();
    }

    private function setTenantStatus(string $uuid, string $status): void
    {
        $this->runAsSystem(fn () => $this->connection()->table('tenants')
            ->where('uuid', '=', $uuid)->update(['status' => $status]));
    }

    private function subscriptionCount(): int
    {
        return (int) $this->runAsSystem(fn () => WebhookSubscription::query($this->appContext())->count());
    }

    /** An active membership; `admin` (the workspace role) holds webhooks.view and webhooks.manage. */
    private function membership(string $tenant, string $user, string $role = 'admin'): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->runAsSystem(fn () => $this->connection()->table('tenant_memberships')->insert([
            'uuid' => Utils::generateNanoID(12),
            'tenant_uuid' => $tenant,
            'user_uuid' => $user,
            'role' => $role,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    /** @param list<string> $directPermissions */
    private function makeUser(string $role, array $directPermissions = []): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'hooks_' . $uuid,
            'email' => $uuid . '@webhook-workspaces.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, $role));
        foreach ($directPermissions as $slug) {
            $aegis->assignPermission($uuid, $slug, 'thallo');
        }
        $aegis->invalidateAllCache();

        return $uuid;
    }

    /**
     * A session token: the framework's webhook controller reads the signed-in user from the session
     * (RequestUserContext), as the admin does; it does not take API keys.
     */
    private function keyFor(string $userUuid): string
    {
        $row = $this->connection()->table('users')->where('uuid', '=', $userUuid)->first();
        self::assertIsArray($row);
        $session = $this->container()->get(AuthenticationService::class)->issueSession($row);
        self::assertIsString($session['access_token'] ?? null, 'a session must be issued');

        return 'session:' . $session['access_token'];
    }

    /**
     * As the admin sends it: in the workspace picked in the sidebar (`X-Tenant-Id`), A by default.
     *
     * @param array<string, mixed>|null $body
     */
    private function call(
        string $method,
        string $path,
        string $key,
        ?array $body = null,
        ?string $workspace = null,
    ): Response {
        $request = $this->request($method, $path, $key, $body);
        $request->headers->set('X-Tenant-Id', $workspace ?? self::$tenantAUuid);

        return $this->send($request);
    }

    /** Handles and terminates `$request`, as the server does: a request's workspace pin ends with it. */
    private function send(Request $request): Response
    {
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);

        return $response;
    }

    /** @param array<string, mixed>|null $body */
    private function request(string $method, string $path, string $key, ?array $body = null): Request
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (str_starts_with($key, 'session:')) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . substr($key, 8);
        } else {
            $server['HTTP_AUTHORIZATION'] = 'Bearer unused-clears-the-auth-middleware-bearer-gate';
            $server['HTTP_X_API_KEY'] = $key;
        }

        $content = $body === null ? null : (string) json_encode($body);

        return Request::create($path, $method, [], [], [], $server, $content);
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return (array) ($decoded['data'] ?? []);
    }

    /** @return array<string, mixed> */
    private function errors(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return (array) ($decoded['errors'] ?? $decoded['error']['details'] ?? $decoded['data'] ?? []);
    }
}
