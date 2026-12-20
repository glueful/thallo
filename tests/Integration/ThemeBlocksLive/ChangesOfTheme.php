<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Authorization\PermissionRequirementAuthority;
use Thallo\Contracts\Layouts\LayoutSurfaceRegistry;
use Thallo\Core\Content\Blocks\Loss\DbContentLossTitles;
use Thallo\Core\Content\Blocks\Loss\LossWorkspaces;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\ThemeBlocks\LostBlocks;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;

/** A site on a theme that draws both of {@see LostBlocks}, and another theme that draws only one of them. */
trait ChangesOfTheme
{
    use LostBlocks;
    use ThemeFolders;

    private const NEST = ['templates/blocks/lostnest.twig' => '{{ block.inner }}'];

    private string $draws = '';
    private string $hides = '';

    private function themesToChoose(): void
    {
        $this->blocksToLose();
        $this->draws = $this->theme(['templates/blocks/lostcard.twig' => 'card'] + self::NEST);
        $this->hides = $this->theme(self::NEST);
        $this->choose($this->draws);
    }

    /** As another request does it: past what this one remembers. */
    private function choose(string $theme): void
    {
        $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
        $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        $this->container()->get(SettingsStore::class)->clearCache();
    }

    /**
     * The controller as the container makes it, but for these arguments, and for a user who may view content.
     *
     * @param array<string,mixed> $with by the parameter's name
     */
    private function settingsApi(array $with = []): GeneralSettingsController
    {
        $with += ['lossTitles' => new DbContentLossTitles(
            $this->connection(),
            new class implements PermissionRequirementAuthority {
                public function allows(Request $request, array $requirements): bool
                {
                    return true;
                }
            },
            $this->container()->get(LayoutSurfaceRegistry::class),
            $this->container()->get(LossWorkspaces::class),
        )];
        $arguments = [];
        $constructor = new \ReflectionMethod(GeneralSettingsController::class, '__construct');
        foreach ($constructor->getParameters() as $parameter) {
            $type = (string) $parameter->getType()?->getName();
            $arguments[$parameter->getName()] = match (true) {
                array_key_exists($parameter->getName(), $with) => $with[$parameter->getName()],
                $this->container()->has($type) => $this->container()->get($type),
                default => $parameter->getDefaultValue(),
            };
        }
        return new GeneralSettingsController(...$arguments);
    }

    /** @param array<string,mixed> $settings */
    private function save(
        array $settings,
        ?GeneralSettingsController $api = null,
        string $user = self::USER,
    ): Response {
        $this->container()->get(SettingsStore::class)->clearCache(); // a request of its own
        $request = Request::create('/v1/admin/settings/general', 'PUT');
        $request->attributes->set('user', ['uuid' => $user]);
        return ($api ?? $this->settingsApi())->update(new UpdateGeneralSettingsData(...$settings), $request);
    }

    /** @return array<string,mixed> the loss that a refusal answers with */
    private static function loss(Response $answer): array
    {
        $body = (array) json_decode((string) $answer->getContent(), true);
        self::assertSame(409, $answer->getStatusCode(), substr((string) $answer->getContent(), 0, 2000));
        self::assertSame('CONTENT_WOULD_DISAPPEAR', $body['error']['details']['code'] ?? null, $body['message']);
        return $body['error']['details']['loss'];
    }

    /** @return array<string,string> what is stored of the settings */
    private function stored(): array
    {
        $rows = $this->connection()->table('settings')->get();
        $stored = array_column(array_map(static fn ($row): array => (array) $row, $rows), 'value', 'key');
        ksort($stored);
        return $stored;
    }

    /** @param list<array<string,mixed>> $blocks */
    private function publishedWith(array $blocks, string $title = 'Page'): string
    {
        [$entry] = $this->entry();
        $this->saveBody($entry, $blocks, $title);
        $this->publisher()->publish($entry, 'en', self::USER);
        return $entry;
    }
}
