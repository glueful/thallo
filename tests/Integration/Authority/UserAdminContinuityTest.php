<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Authority;

use Thallo\Core\Http\Controllers\UserAdminController;
use Thallo\Core\Http\DTOs\UpdateUserData;
use Thallo\Core\Tests\Support\AppTestCase;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;

final class UserAdminContinuityTest extends AppTestCase
{
    /** @var list<string> */
    private array $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $uuid) {
            $this->connection()->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
            $this->connection()->table('users')->where('uuid', '=', $uuid)->delete();
        }
        $this->users = [];
        parent::tearDown();
    }

    public function testSecondSuperuserDeletionIsBlocked(): void
    {
        $first = $this->makeUser('superuser');
        $second = $this->makeUser('superuser');
        $actor = $this->makeUser();
        $controller = $this->container()->get(UserAdminController::class);

        self::assertSame(200, $controller->destroy($this->requestAs($actor), $first)->getStatusCode());
        self::assertSame(403, $controller->destroy($this->requestAs($actor), $second)->getStatusCode());
        self::assertNull($this->deletedAt($second));
    }

    /**
     * Pins glueful/users 2.5.2: with an exclude uuid, emailExists()/usernameExists() reported every
     * value as free, so taking another user's email or username went past this check to the unique
     * index instead of the field error.
     */
    public function testUpdatingToAnotherUsersEmailOrUsernameIsAFieldError(): void
    {
        $taken = $this->makeUser();
        $editing = $this->makeUser();
        $actor = $this->makeUser('superuser');
        $controller = $this->container()->get(UserAdminController::class);
        $request = Request::create('/v1/admin/users/' . $editing, 'PATCH');
        $request->attributes->set('user', ['uuid' => $actor]);

        $byEmail = $controller->update(new UpdateUserData(email: $taken . '@user-admin.test'), $request, $editing);
        self::assertSame(422, $byEmail->getStatusCode(), (string) $byEmail->getContent());
        self::assertStringContainsString('A user with this email already exists.', (string) $byEmail->getContent());

        $byUsername = $controller->update(new UpdateUserData(username: 'u_' . $taken), $request, $editing);
        self::assertSame(422, $byUsername->getStatusCode(), (string) $byUsername->getContent());
        self::assertStringContainsString(
            'A user with this username already exists.',
            (string) $byUsername->getContent(),
        );

        // The user's own values are not "taken".
        $own = $controller->update(new UpdateUserData(email: $editing . '@user-admin.test'), $request, $editing);
        self::assertSame(200, $own->getStatusCode(), (string) $own->getContent());
    }

    private function makeUser(?string $role = null): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'u_' . $uuid,
            'email' => $uuid . '@user-admin.test',
            'password' => 'x',
            'status' => 'active',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        if ($role !== null) {
            self::assertTrue($this->container()->get(AegisPermissionProvider::class)->assignRole($uuid, $role));
        }
        return $uuid;
    }

    private function requestAs(string $actorUuid): Request
    {
        $request = Request::create('/v1/admin/users', 'DELETE');
        $request->attributes->set('user', ['uuid' => $actorUuid]);
        return $request;
    }

    private function deletedAt(string $uuid): mixed
    {
        $row = $this->connection()->table('users')->select(['deleted_at'])
            ->where('uuid', '=', $uuid)->first();
        return is_array($row) ? ($row['deleted_at'] ?? null) : null;
    }
}
