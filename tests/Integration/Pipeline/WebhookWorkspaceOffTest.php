<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Pipeline;

use Glueful\Api\Webhooks\WebhookSubscription;
use Glueful\Application;
use Glueful\Auth\AuthenticationService;
use Glueful\Bindings\BindingRegistry;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Without workspace enforcement (tenancy's control plane present, its enforcement not running), a
 * webhook subscription cannot be bound to a workspace: the admin's create answers a field error on
 * `workspace_uuid` and creates nothing, while an unbound subscription is created as before.
 */
final class WebhookWorkspaceOffTest extends AppTestCase
{
    private const BASE = '/v1/admin/webhooks/subscriptions';

    private string $user = '';

    protected function tearDown(): void
    {
        $db = $this->connection();
        $db->getPDO()->exec("DELETE FROM webhook_subscriptions WHERE url LIKE 'https://93.184.216.3%'");
        if ($this->user !== '') {
            $db->table('user_roles')->where('user_uuid', '=', $this->user)->delete();
            $db->table('users')->where('uuid', '=', $this->user)->delete();
        }
        parent::tearDown();
    }

    public function testAWorkspaceCannotBeChosenWhileWorkspacesAreNotEnforced(): void
    {
        self::assertFalse(
            BindingRegistry::fromContext($this->appContext())->enforcing($this->appContext(), 'tenant'),
            'sanity: workspace bindings are not enforced in this suite',
        );
        $token = $this->superuserToken();
        $before = WebhookSubscription::query($this->appContext())->count();

        $bound = $this->post($token, [
            'url' => 'https://93.184.216.34/hooks/a', 'events' => ['entry.*'], 'workspace_uuid' => 'anyworkspace',
        ]);
        $unbound = $this->post($token, ['url' => 'https://93.184.216.36/hooks/all', 'events' => ['entry.*']]);

        self::assertSame(422, $bound->getStatusCode(), (string) $bound->getContent());
        $decoded = json_decode((string) $bound->getContent(), true);
        self::assertArrayHasKey('workspace_uuid', (array) ($decoded['errors'] ?? $decoded['error']['details'] ?? []));
        self::assertSame(201, $unbound->getStatusCode(), (string) $unbound->getContent());
        self::assertSame($before + 1, WebhookSubscription::query($this->appContext())->count());
    }

    private function superuserToken(): string
    {
        $this->user = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $this->user,
            'username' => 'hooksoff_' . $this->user,
            'email' => $this->user . '@webhook-off.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($this->user, 'superuser'));
        $aegis->invalidateAllCache();
        $row = $this->connection()->table('users')->where('uuid', '=', $this->user)->first();
        self::assertIsArray($row);

        return (string) $this->container()->get(AuthenticationService::class)->issueSession($row)['access_token'];
    }

    /** @param array<string, mixed> $body */
    private function post(string $token, array $body): Response
    {
        $request = Request::create(self::BASE, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ], (string) json_encode($body));
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);

        return $response;
    }
}
