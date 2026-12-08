<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Authority;

use Thallo\Core\Content\Authorization\RoleMatrix;
use Thallo\Core\Content\Authorization\RolePolicyDiagnostics;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Tenancy\Enablement\TenancyDiagnostics;

/**
 * "View costs" / "Edit costs" (cost, barcode and scanning design §2): the Aegis superuser and
 * administrator roles hold both through dependent migration 018; a new install's workspace owner
 * and admin hold both through its config/tenancy.php. An existing install's config is the
 * operator's own copy, never rewritten: a role that can manage commerce without the cost slugs is
 * reported (info, not a warning, since the restriction may be deliberate), never granted.
 */
final class CostPermissionsTest extends AppTestCase
{
    private const SLUGS = ['commerce.costs.view', 'commerce.costs.edit'];

    /** @return list<string> */
    private function permissionsFor(string $roleSlug): array
    {
        $stmt = $this->connection()->getPDO()->prepare(
            'SELECT p.slug FROM roles r
             JOIN role_permissions rp ON rp.role_uuid = r.uuid
             JOIN permissions p ON p.uuid = rp.permission_uuid
             WHERE r.slug = :slug'
        );
        $stmt->execute(['slug' => $roleSlug]);
        return array_values(array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function testMigrationGrantsSuperuserAndAdministratorOnly(): void
    {
        foreach (['superuser', 'administrator'] as $role) {
            foreach (self::SLUGS as $slug) {
                self::assertContains($slug, $this->permissionsFor($role), "{$role} holds {$slug}");
            }
        }
        foreach (self::SLUGS as $slug) {
            self::assertNotContains($slug, $this->permissionsFor('workspace_manager'));
        }

        require_once dirname(__DIR__, 3) . '/core/database/dependent-migrations/018_GrantCostPermissions.php';
        $migration = new \GrantCostPermissions();
        $migration->up($this->connection()->getSchemaBuilder());
        self::assertSame(2, $this->connection()->table('permissions')->whereIn('slug', self::SLUGS)->count());
        $held = array_count_values($this->permissionsFor('administrator'));
        foreach (self::SLUGS as $slug) {
            self::assertSame(1, $held[$slug] ?? 0, "{$slug} granted once");
        }
    }

    public function testNewInstallOwnerAndAdminHoldCostSlugs(): void
    {
        $matrix = new RoleMatrix($this->appContext());
        foreach (self::SLUGS as $slug) {
            self::assertTrue($matrix->allows('owner', $slug));
            self::assertTrue($matrix->allows('admin', $slug));
            self::assertFalse($matrix->allows('member', $slug));
            self::assertFalse($matrix->allows('viewer', $slug));
        }

        $skeleton = require dirname(__DIR__, 3) . '/skeleton/config/tenancy.php';
        $repo = require dirname(__DIR__, 3) . '/config/tenancy.php';
        self::assertSame($repo['role_matrix'], $skeleton['role_matrix']);
    }

    public function testCostCapabilityGapsNameRolesWithManageButNoCostView(): void
    {
        $old = [
            'owner' => ['commerce.view', 'commerce.manage', 'commerce.costs.view'],
            'admin' => ['commerce.view', 'commerce.manage'],
            'member' => ['content.view'],
        ];
        self::assertSame(['admin'], RolePolicyDiagnostics::costCapabilityGapsIn($old));
        self::assertSame(
            [],
            $this->container()->get(RolePolicyDiagnostics::class)->costCapabilityGaps(),
        );
    }

    public function testTenancyReportShowsCostPermissions(): void
    {
        $section = $this->container()->get(TenancyDiagnostics::class)->report()['sections']['cost_permissions'];
        self::assertSame(['status' => 'ok', 'detail' => []], $section);

        self::assertSame(
            [
                'status' => 'info',
                'detail' => [
                    'roles' => ['admin'],
                    'message' => "Workspace roles admin can manage commerce but can't see costs. If they "
                        . 'should, add commerce.costs.view (and commerce.costs.edit) to them in '
                        . 'config/tenancy.php.',
                ],
            ],
            TenancyDiagnostics::costPermissionsSection(['admin']),
        );
    }
}
