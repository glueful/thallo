<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\Store\ThemeFiles;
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
        if ($result->partsOmitted && $result->stops === []) {
            $isUsed .= ' A live theme stays live without these blocks and starter pages.';
        }
        return $this->report($result, $name, $isUsed);
    }

    /** A theme that is not on the site yet, unpacked for as long as it takes. */
    private function checkZip(string $zip): int
    {
        $reader = ($this->reader ?? throw new \LogicException('Built without a reader.'))();
        $folder = null;
        try {
            $folder = ThemeFiles::temporary('check');
            $leftOut = $reader->extract($zip, $folder);
        } catch (\RuntimeException $e) {
            $folder === null ?: ThemeFiles::removeTemporary($folder);
            $this->error($e instanceof ThemeArchiveRefused
                ? ThemeText::plain($e->getMessage())
                : 'The zip could not be unpacked: the server\'s temporary folder cannot be written to, or is full.');
            return self::FAILURE;
        }
        try {
            $result = ($this->check)()->check($folder, ThemeManifest::nameFor($folder));
            $exit = $this->report($result, basename($zip), ' It cannot be installed.', true);
            (new ThemeReviewPrinter($this->output))
                ->section('Left out of the zip, because a site uses its own:', $leftOut);
            return $exit;
        } finally {
            ThemeFiles::removeTemporary($folder);
        }
    }

    /** @return list<int> Ctrl-C and a stop, which would end PHP before it removes what it unpacked */
    public function getSubscribedSignals(): array
    {
        return SignalRegistry::isSupported() ? [\SIGINT, \SIGTERM] : [];
    }

    /** Ends it, as the signal does by itself, but by way of what PHP does when it ends. */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        return 128 + $signal;
    }

    /** @param string $ifNot what its problems mean for it */
    private function report(ThemeCheckResult $result, string $name, string $ifNot, bool $isZip = false): int
    {
        (new ThemeReviewPrinter($this->output))->check($result->toArray(), $isZip);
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
