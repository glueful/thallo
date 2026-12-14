<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support\Rbac;

use Glueful\Auth\ApiKey\ApiKeyService;

/** Users who can send a whole request through the kernel, its middleware included. */
trait SignsInWithApiKeys
{
    use GrantsPermissions;

    /** @var list<string> */
    private array $signedIn = [];

    /**
     * @param list<string> $permissions
     * @return array{uuid: string, headers: array<string,string>} the user, and what each request of theirs has
     */
    protected function signIn(string $role, array $permissions): array
    {
        $user = $this->userWith($role, $permissions);
        $this->signedIn[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => str_replace('-', '_', $role) . '_' . substr($user, 0, 6),
            'email' => "{$user}@example.test", 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $key = ApiKeyService::create($this->appContext(), [
            'user_uuid' => $user, 'name' => $role, 'scopes' => ['*'],
        ])['plain'];
        return ['uuid' => $user, 'headers' => [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
            'HTTP_X_API_KEY' => (string) $key,
        ]];
    }

    protected function signEveryoneOut(): void
    {
        if ($this->signedIn !== []) {
            $this->connection()->table('api_keys')->whereIn('user_uuid', $this->signedIn)->forceDelete();
            $this->connection()->table('users')->whereIn('uuid', $this->signedIn)->forceDelete();
            $this->signedIn = [];
        }
        $this->scrubGrants();
    }
}
