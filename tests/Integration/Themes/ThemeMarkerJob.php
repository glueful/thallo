<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Queue\Job;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\TwigFactory;

use function db;

/**
 * Renders the active theme's marker.twig in a worker, a line to a file each time, and between two
 * renders does what another process would: changes a record, or the chosen theme.
 */
final class ThemeMarkerJob extends Job
{
    public const QUEUE = 'theme-marker';

    public function handle(): void
    {
        $context = $this->context;
        if (!$context instanceof ApplicationContext) {
            throw new \RuntimeException('ThemeMarkerJob requires an ApplicationContext.');
        }
        $data = $this->getPayload()['data'];
        $container = $context->getContainer();
        foreach ($data['steps'] as [$step, $what]) {
            match ($step) {
                'render' => file_put_contents(
                    $data['out'],
                    "{$what}: " . $container->get(TwigFactory::class)->environment()->render('marker.twig')
                        . ' unit ' . $container->get(ThemeResolver::class)->unit() . "\n",
                    FILE_APPEND,
                ),
                'record' => self::replace($what['file'], $what['contents']),
                'choose' => self::choose($context, $what),
            };
        }
    }

    private static function replace(string $file, string $contents): void
    {
        file_put_contents($file . '.tmp', $contents);
        rename($file . '.tmp', $file);
    }

    private static function choose(ApplicationContext $context, string $theme): void
    {
        db($context)->table('settings')->where(['key' => 'theme'])->delete();
        db($context)->table('settings')
            ->insert(['key' => 'theme', 'value' => $theme, 'updated_at' => date('Y-m-d H:i:s')]);
    }
}
