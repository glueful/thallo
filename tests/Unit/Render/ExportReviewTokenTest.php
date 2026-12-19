<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\ThemeBlocks\ExportSelection;
use Thallo\Render\Themes\Archive\ExportReviewToken;

/** A review of what goes into a theme's zip is found only by whom, where and for what it was made. */
final class ExportReviewTokenTest extends TestCase
{
    private const KEY = 'the-site-key';
    private const PAGE = ['uuid' => 'page00000001', 'locale' => 'en', 'name' => 'home', 'label' => 'Home'];

    public function testItIsFoundAsItWasMade(): void
    {
        $found = $this->find($this->token(), self::KEY, 'ada', 'ws-a', 'Shop', 1000);
        self::assertNotNull($found);
        self::assertSame(
            ['pages' => [self::PAGE], 'blocks' => ['card'], 'without_pictures' => ['pic000000001']],
            $found->selection->toArray(),
        );
        self::assertSame(['page page00000001 en' => str_repeat('a', 64)], $found->sources);
        self::assertTrue($found->withOverrides);
    }

    /** @return array<string,array{string,string,string,string,int}> */
    public static function others(): array
    {
        return [
            'another user' => [self::KEY, 'bob', 'ws-a', 'shop', 1000],
            'another workspace' => [self::KEY, 'ada', 'ws-b', 'shop', 1000],
            'another theme' => [self::KEY, 'ada', 'ws-a', 'blog', 1000],
            'after its hour' => [self::KEY, 'ada', 'ws-a', 'shop', 1000 + ExportReviewToken::LIFETIME + 1],
            'another site' => ['another-key', 'ada', 'ws-a', 'shop', 1000],
            'no key' => ['', 'ada', 'ws-a', 'shop', 1000],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('others')]
    public function testForAnyOtherItIsNotThere(
        string $key,
        string $user,
        string $workspace,
        string $theme,
        int $now,
    ): void {
        self::assertNull($this->find($this->token(), $key, $user, $workspace, $theme, $now));
    }

    public function testAChangedOneOrAnotherKindOfTokenIsNotThere(): void
    {
        [$payload, $signature] = explode('.', $this->token());
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        $data['s']['blocks'] = ['card', 'more'];
        $changed = rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=') . ".{$signature}";
        self::assertNull($this->find($changed, self::KEY, 'ada', 'ws-a', 'shop', 1000));
        // Signed with the site's key itself, as another kind of token of the site would be.
        $plain = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, self::KEY, true)), '+/', '-_'), '=');
        self::assertNull($this->find("{$payload}.{$plain}", self::KEY, 'ada', 'ws-a', 'shop', 1000));
        self::assertNull($this->find('nonsense', self::KEY, 'ada', 'ws-a', 'shop', 1000));
    }

    private function token(): string
    {
        $selection = new ExportSelection([self::PAGE], ['card'], ['pic000000001']);
        return (new ExportReviewToken('ada', 'ws-a', 'Shop', true, $selection, [
            'page page00000001 en' => str_repeat('a', 64),
        ], 1000 + ExportReviewToken::LIFETIME))->mint(self::KEY);
    }

    private function find(
        string $token,
        string $key,
        string $user,
        string $workspace,
        string $theme,
        int $now,
    ): ?ExportReviewToken {
        return ExportReviewToken::find($token, $key, $user, $workspace, $theme, $now);
    }
}
