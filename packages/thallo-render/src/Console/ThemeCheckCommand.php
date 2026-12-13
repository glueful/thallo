<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeManifest;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeText;

/**
 * `render:theme:check <name>` — everything wrong with a theme on disk, or in a .zip, as file, line and message,
 * and what in it runs in a visitor's browser. Exits 1 when anything refuses the theme.
 */
#[AsCommand(
    name: 'render:theme:check',
    description: 'Check a theme on disk and list every problem in it.',
)]
final class ThemeCheckCommand extends BaseCommand
{
    private readonly ThemeResolver $themes;

    /**
     * @param \Closure(): ThemeCheck $check
     * @param ?\Closure(): ThemeArchiveReader $reader for a zip
     */
    public function __construct(
        private readonly \Closure $check,
        string $appThemesDir,
        string $packThemesDir,
        ?ThemeResolver $themes = null,
        private readonly ?\Closure $reader = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme: a folder in themes/, default, or a .zip');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');
        if (preg_match('/\.zip\z/i', $name) === 1 && is_file($name)) {
            return $this->checkZip($name);
        }
        $isName = preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $name) === 1;
        try {
            $theme = $isName ? $this->themes->resolve($name) : null;
        } catch (ThemeConfigError $e) {
            $this->error(ThemeText::plain($e->getMessage()));
            return self::FAILURE;
        }
        if ($theme === null) {
            $this->error(sprintf('There is no theme "%s" in themes/.', ThemeText::plain($name)));
            return self::FAILURE;
        }

        $result = ($this->check)()->check($theme->dir, $theme->version === null ? null : $name);
        $isUsed = $result->stops === [] ? ' It keeps its card on the Appearance page.' : '';
        return $this->report($result, $name, $isUsed);
    }

    /** A theme that is not on the site yet, unpacked for as long as it takes. */
    private function checkZip(string $zip): int
    {
        $folder = rtrim(sys_get_temp_dir(), '/') . '/thallo-check-' . bin2hex(random_bytes(8));
        try {
            ThemeIncoming::makeFolder($folder);
            $leftOut = ($this->reader ?? throw new \LogicException('Built without a reader.'))()
                ->extract($zip, $folder);
            $result = ($this->check)()->check($folder, ThemeManifest::nameFor($folder));
            $exit = $this->report($result, basename($zip), ' It cannot be installed.');
            (new ThemeReviewPrinter($this->output))
                ->section('Left out of the zip, because a site uses its own:', $leftOut);
            return $exit;
        } catch (ThemeArchiveRefused $e) {
            $this->error(ThemeText::plain($e->getMessage()));
            return self::FAILURE;
        } finally {
            ThemeFiles::remove($folder);
        }
    }

    /** @param string $ifNot what its problems mean for it */
    private function report(ThemeCheckResult $result, string $name, string $ifNot): int
    {
        (new ThemeReviewPrinter($this->output))->check($result->toArray());
        $name = ThemeText::plain($name);
        if (!$result->passes()) {
            $this->error(sprintf(
                'Theme "%s" has %s.%s',
                $name,
                ThemeReviewPrinter::count(count($result->problems), 'problem'),
                $ifNot,
            ));
            return self::FAILURE;
        }
        $this->success(sprintf('Theme "%s" passes.', $name));
        return self::SUCCESS;
    }
}
