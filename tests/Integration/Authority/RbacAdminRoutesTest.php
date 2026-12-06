<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Authority;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Roles and permissions change only through /v1/admin/rbac, under Thallo's rules. Aegis's own
 * /rbac routes checked a permission slug and nothing else, so an administrator could add
 * system.config to the administrator role, strip the superuser's role, change their own roles and
 * create roles above their own level. Every request here goes through the kernel with the actor's
 * API key, as the admin's calls do.
 */
final class RbacAdminRoutesTest extends AppTestCase
{
    /** @var list<string> */
    private array $users = [];

    /** @var list<string> */
    private array $roles = [];

    /** @var array<string, list<string>> role uuid => permission uuids before the test */
    private array $savedGrants = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['administrator', 'editor'] as $slug) {
            $uuid = $this->roleUuid($slug);
            $this->savedGrants[$uuid] = $this->rolePermissionUuids($uuid);
        }
    }

    protected function tearDown(): void
    {
        $db = $this->connection();
        foreach ($this->savedGrants as $roleUuid => $permissionUuids) {
            $db->getPDO()->prepare('DELETE FROM role_permissions WHERE role_uuid = ?')->execute([$roleUuid]);
            foreach ($permissionUuids as $permissionUuid) {
                $db->table('role_permissions')->insert([
                    'uuid' => Utils::generateNanoID(12),
                    'role_uuid' => $roleUuid,
                    'permission_uuid' => $permissionUuid,
                    'created_at' => gmdate('Y-m-d H:i:s'),
                ]);
            }
        }
        foreach ($this->users as $uuid) {
            $db->table('api_keys')->where('user_uuid', '=', $uuid)->delete();
            $db->table('user_permissions')->where('user_uuid', '=', $uuid)->delete();
            $db->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
            $db->table('users')->where('uuid', '=', $uuid)->delete();
        }
        foreach ($this->roles as $uuid) {
            $db->table('role_permissions')->where('role_uuid', '=', $uuid)->delete();
            $db->getPDO()->prepare('DELETE FROM roles WHERE uuid = ?')->execute([$uuid]);
        }
        $db->getPDO()->exec("DELETE FROM roles WHERE slug LIKE 'rbactest_%'");
        $this->users = [];
        $this->roles = [];
        $this->savedGrants = [];
        $this->aegis()->invalidateAllCache();
        parent::tearDown();
    }

    public function testAegisOwnRoutesAreOff(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));

        self::assertSame(404, $this->call('GET', '/rbac/roles', $key)->getStatusCode());
        // The public site's GET /{path} catch-all answers other methods with 405: nothing handles it.
        self::assertContains($this->call('POST', '/rbac/users/x/roles', $key, ['role_uuids' => ['y']])
            ->getStatusCode(), [404, 405]);
    }

    public function testTheAdminReadsRolesAndPermissions(): void
    {
        $key = $this->keyFor($this->makeUser('administrator'));

        $roles = $this->call('GET', '/v1/admin/rbac/roles?per_page=200', $key);
        self::assertSame(200, $roles->getStatusCode(), (string) $roles->getContent());
        self::assertContains('administrator', $this->slugsIn($roles));

        $permissions = $this->call('GET', '/v1/admin/rbac/permissions?per_page=200', $key);
        self::assertSame(200, $permissions->getStatusCode(), (string) $permissions->getContent());

        $grants = $this->call('GET', '/v1/admin/rbac/roles/' . $this->roleUuid('editor') . '/permissions', $key);
        self::assertSame(200, $grants->getStatusCode(), (string) $grants->getContent());
    }

    public function testAnAdministratorCannotGrantTheAdministratorRoleAnything(): void
    {
        $key = $this->keyFor($this->makeUser('administrator'));
        $adminRole = $this->roleUuid('administrator');
        $before = $this->rolePermissionUuids($adminRole);

        $res = $this->call('PUT', "/v1/admin/rbac/roles/{$adminRole}/permissions", $key, [
            'permission_uuids' => [...$before, $this->permissionUuid('system.config')],
        ]);

        self::assertSame(403, $res->getStatusCode(), (string) $res->getContent());
        self::assertEqualsCanonicalizing($before, $this->rolePermissionUuids($adminRole));
    }

    public function testAnAdministratorGrantsALowerRoleOnlyPermissionsTheyHold(): void
    {
        $key = $this->keyFor($this->makeUser('administrator'));
        $editor = $this->roleUuid('editor');
        $before = $this->rolePermissionUuids($editor);

        $denied = $this->call('PUT', "/v1/admin/rbac/roles/{$editor}/permissions", $key, [
            'permission_uuids' => [...$before, $this->permissionUuid('system.config')],
        ]);
        self::assertSame(403, $denied->getStatusCode(), (string) $denied->getContent());
        self::assertEqualsCanonicalizing($before, $this->rolePermissionUuids($editor));

        $held = $this->permissionUuid('users.view');
        $allowed = $this->call('PUT', "/v1/admin/rbac/roles/{$editor}/permissions", $key, [
            'permission_uuids' => array_values(array_unique([...$before, $held])),
        ]);
        self::assertSame(200, $allowed->getStatusCode(), (string) $allowed->getContent());
        self::assertContains($held, $this->rolePermissionUuids($editor));
    }

    public function testAnAdministratorCannotCreateARoleAtOrAboveTheirLevel(): void
    {
        $key = $this->keyFor($this->makeUser('administrator'));

        $high = $this->call('POST', '/v1/admin/rbac/roles', $key, [
            'name' => 'High', 'slug' => 'rbactest_high', 'level' => 80,
        ]);
        self::assertSame(403, $high->getStatusCode(), (string) $high->getContent());

        $child = $this->call('POST', '/v1/admin/rbac/roles', $key, [
            'name' => 'Child', 'slug' => 'rbactest_child', 'level' => 20,
            'parent_uuid' => $this->roleUuid('superuser'),
        ]);
        self::assertSame(403, $child->getStatusCode(), (string) $child->getContent());

        $ok = $this->call('POST', '/v1/admin/rbac/roles', $key, [
            'name' => 'Low', 'slug' => 'rbactest_low', 'level' => 20,
        ]);
        self::assertSame(201, $ok->getStatusCode(), (string) $ok->getContent());
        self::assertNull($this->roleRow('rbactest_high'));
        self::assertNull($this->roleRow('rbactest_child'));
    }

    public function testAnAdministratorCannotEditOrDeleteTheirOwnLevelOrAbove(): void
    {
        $key = $this->keyFor($this->makeUser('administrator'));

        foreach (['administrator', 'superuser'] as $slug) {
            $uuid = $this->roleUuid($slug);
            self::assertSame(403, $this->call('PUT', "/v1/admin/rbac/roles/{$uuid}", $key, ['description' => 'x'])
                ->getStatusCode(), "edit {$slug}");
            self::assertSame(403, $this->call('DELETE', "/v1/admin/rbac/roles/{$uuid}", $key)
                ->getStatusCode(), "delete {$slug}");
            self::assertNotNull($this->roleRow($slug));
        }

        $low = $this->makeRole('rbactest_edit', 20);
        self::assertSame(403, $this->call('PUT', "/v1/admin/rbac/roles/{$low}", $key, [
            'parent_uuid' => $this->roleUuid('administrator'),
        ])->getStatusCode(), 'a lower role may not inherit from the actor\'s own level');
        self::assertSame(200, $this->call('PUT', "/v1/admin/rbac/roles/{$low}", $key, ['description' => 'ok'])
            ->getStatusCode());
        self::assertSame(200, $this->call('DELETE', "/v1/admin/rbac/roles/{$low}", $key)->getStatusCode());
    }

    public function testDirectPermissionsFollowTheSameRules(): void
    {
        $admin = $this->makeUser('administrator');
        $key = $this->keyFor($admin);
        $editorUser = $this->makeUser('editor');
        $peer = $this->makeUser('administrator');

        $grant = fn (string $user, string $slug): Response => $this->call(
            'POST',
            '/v1/admin/rbac/permissions/batch-assign',
            $key,
            ['user_uuid' => $user, 'permissions' => [['permission' => $slug, 'resource' => '*']]],
        );

        self::assertSame(403, $grant($editorUser, 'system.config')->getStatusCode(), 'not held');
        self::assertSame(403, $grant($admin, 'users.view')->getStatusCode(), 'not on yourself');
        self::assertSame(403, $grant($peer, 'users.view')->getStatusCode(), 'not on a peer');
        self::assertFalse($this->aegis()->can($editorUser, 'system.config', '*'));

        $ok = $grant($editorUser, 'users.view');
        self::assertSame(200, $ok->getStatusCode(), (string) $ok->getContent());

        self::assertSame(403, $this->call('POST', '/v1/admin/rbac/permissions/batch-revoke', $key, [
            'user_uuid' => $peer, 'permission_slugs' => ['users.view'],
        ])->getStatusCode(), 'revoking from a peer');
        self::assertSame(200, $this->call('POST', '/v1/admin/rbac/permissions/batch-revoke', $key, [
            'user_uuid' => $editorUser, 'permission_slugs' => ['users.view'],
        ])->getStatusCode());
    }

    public function testTheSuperuserEditsAnyRoleButTheirOwn(): void
    {
        $key = $this->keyFor($this->makeUser('superuser'));
        $adminRole = $this->roleUuid('administrator');
        $before = $this->rolePermissionUuids($adminRole);

        $res = $this->call('PUT', "/v1/admin/rbac/roles/{$adminRole}/permissions", $key, [
            'permission_uuids' => [...$before, $this->permissionUuid('system.config')],
        ]);
        self::assertSame(200, $res->getStatusCode(), (string) $res->getContent());

        $superuser = $this->roleUuid('superuser');
        self::assertSame(403, $this->call('PUT', "/v1/admin/rbac/roles/{$superuser}", $key, ['status' => 'inactive'])
            ->getStatusCode(), 'the superuser role is fixed');
    }

    private function aegis(): AegisPermissionProvider
    {
        return $this->container()->get(AegisPermissionProvider::class);
    }

    private function makeUser(string $role): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'rbac_' . $uuid,
            'email' => $uuid . '@rbac-admin.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        self::assertTrue($this->aegis()->assignRole($uuid, $role));
        $this->aegis()->invalidateAllCache();

        return $uuid;
    }

    private function makeRole(string $slug, int $level): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('roles')->insert([
            'uuid' => $uuid,
            'name' => $slug,
            'slug' => $slug,
            'description' => 'rbac admin test',
            'level' => $level,
            'is_system' => false,
            'status' => 'active',
        ]);
        $this->roles[] = $uuid;

        return $uuid;
    }

    private function keyFor(string $userUuid): string
    {
        return (string) ApiKeyService::create($this->appContext(), [
            'user_uuid' => $userUuid,
            'name' => 'rbac-admin-routes',
            // An unscoped key is refused by content_permission; the admin's own keys carry scopes.
            'scopes' => ['*'],
        ])['plain'];
    }

    private function roleUuid(string $slug): string
    {
        $row = $this->roleRow($slug);
        self::assertIsArray($row, "role {$slug} must exist");

        return (string) $row['uuid'];
    }

    /** @return array<string,mixed>|null */
    private function roleRow(string $slug): ?array
    {
        $row = $this->connection()->table('roles')->select(['uuid'])->where('slug', '=', $slug)
            ->whereNull('deleted_at')->first();

        return is_array($row) ? $row : null;
    }

    private function permissionUuid(string $slug): string
    {
        $row = $this->connection()->table('permissions')->select(['uuid'])->where('slug', '=', $slug)->first();
        self::assertIsArray($row, "permission {$slug} must exist");

        return (string) $row['uuid'];
    }

    /** @return list<string> */
    private function rolePermissionUuids(string $roleUuid): array
    {
        $rows = $this->connection()->table('role_permissions')->select(['permission_uuid'])
            ->where('role_uuid', '=', $roleUuid)->whereNull('deleted_at')->get();

        return array_map(static fn (array $r): string => (string) $r['permission_uuid'], $rows);
    }

    /** @return list<string> */
    private function slugsIn(Response $response): array
    {
        $json = json_decode((string) $response->getContent(), true);
        $data = $json['data'] ?? [];
        $rows = is_array($data) && array_is_list($data) ? $data : ($data['data'] ?? $data['roles'] ?? []);

        return array_map(static fn (array $r): string => (string) ($r['slug'] ?? ''), $rows);
    }

    /** @param array<string,mixed> $body */
    private function call(string $method, string $path, string $key, array $body = []): Response
    {
        return $this->handle(Request::create($path, $method, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
            'HTTP_X_API_KEY' => $key,
        ], $body === [] ? null : (string) json_encode($body)));
    }
}
