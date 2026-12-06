<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Http;

use Glueful\Auth\AuthenticationService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Glueful\Permissions\PermissionManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Webhooks on a site with workspaces off: the global role decides. Administrators hold
 * webhooks.view and webhooks.manage (migration 017) without system.config, which keeps guarding the
 * framework's extension manager; an editor holds neither. With workspaces on, see
 * WebhookWorkspacesTest.
 */
final class WebhookPermissionsTest extends AppTestCase
{
    private const BASE = '/v1/admin/webhooks/subscriptions';

    /** @var list<string> */
    private array $users = [];

    protected function tearDown(): void
    {
        $db = $this->connection();
        $db->getPDO()->exec('DELETE FROM webhook_subscriptions');
        foreach ($this->users as $uuid) {
            $db->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
            $db->table('users')->where('uuid', '=', $uuid)->delete();
        }
        parent::tearDown();
    }

    public function testAnAdministratorManagesWebhooksWithoutSystemConfig(): void
    {
        $admin = $this->makeUser('administrator');
        $token = $this->tokenFor($admin);

        $created = $this->call('POST', self::BASE, $token, [
            'url' => 'https://93.184.216.34/hooks/admin',
            'events' => ['entry.*'],
        ]);
        self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $uuid = (string) (json_decode((string) $created->getContent(), true)['data']['uuid'] ?? '');
        self::assertNull(json_decode((string) $created->getContent(), true)['data']['binding'] ?? null);

        self::assertSame(200, $this->call('GET', self::BASE, $token)->getStatusCode());
        self::assertSame(200, $this->call('PATCH', self::BASE . '/' . $uuid, $token, ['is_active' => false])
            ->getStatusCode());
        self::assertSame(200, $this->call('GET', '/v1/admin/webhooks/deliveries', $token)->getStatusCode());
        self::assertSame(200, $this->call('DELETE', self::BASE . '/' . $uuid, $token)->getStatusCode());

        $permissions = PermissionManager::getInstance(null, $this->appContext());
        self::assertFalse($permissions->can($admin, 'system.config.edit', 'system'), 'extensions stay closed');
    }

    public function testAnEditorCannotReachTheWebhooks(): void
    {
        $token = $this->tokenFor($this->makeUser('editor'));

        self::assertSame(403, $this->call('GET', self::BASE, $token)->getStatusCode());
        self::assertSame(403, $this->call('POST', self::BASE, $token, [
            'url' => 'https://93.184.216.34/hooks/editor',
            'events' => ['entry.*'],
        ])->getStatusCode());
    }

    public function testEveryWebhookRouteIsGatedByAWebhookPermission(): void
    {
        $reads = ['listSubscriptions', 'getSubscription', 'getSubscriptionStats', 'listDeliveries', 'getDelivery'];
        $seen = 0;
        foreach ($this->router()->getAllRoutes() as $route) {
            if (!str_starts_with((string) $route['path'], '/v1/admin/webhooks/')) {
                continue;
            }
            $seen++;
            $action = is_array($route['handler'] ?? null) ? (string) ($route['handler'][1] ?? '') : '';
            $expected = in_array($action, $reads, true) ? 'webhooks.view' : 'webhooks.manage';
            self::assertContains(
                'content_permission:' . $expected,
                (array) ($route['middleware'] ?? []),
                $route['method'] . ' ' . $route['path'],
            );
            self::assertContains('admin_tenant_binding', (array) ($route['middleware'] ?? []));
        }
        self::assertSame(11, $seen);
    }

    private function makeUser(string $role): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'hookperm_' . $uuid,
            'email' => $uuid . '@webhook-permissions.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, $role));
        $aegis->invalidateAllCache();

        return $uuid;
    }

    private function tokenFor(string $userUuid): string
    {
        $row = $this->connection()->table('users')->where('uuid', '=', $userUuid)->first();
        self::assertIsArray($row);
        $session = $this->container()->get(AuthenticationService::class)->issueSession($row);
        self::assertIsString($session['access_token'] ?? null);

        return (string) $session['access_token'];
    }

    /** @param array<string, mixed>|null $body */
    private function call(string $method, string $path, string $token, ?array $body = null): Response
    {
        $request = Request::create($path, $method, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ], $body === null ? null : (string) json_encode($body));

        return $this->handle($request);
    }
}
