<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * `render:theme:check <name>` — everything wrong with a theme on disk, as file, line and message,
 * and what in it runs in a visitor's browser. Exits 1 when anything refuses the theme.
 */
#[AsCommand(
    name: 'render:theme:check',
    description: 'Check a theme on disk and list every problem in it.',
)]
final class ThemeCheckCommand extends BaseCommand
{
    private readonly ThemeResolver $themes;

    /** @param \Closure(): ThemeCheck $check */
    public function __construct(
        private readonly \Closure $check,
        string $appThemesDir,
        string $packThemesDir,
        ?ThemeResolver $themes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme: a folder in themes/, or default');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');
        $isName = preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $name) === 1;
        try {
            $theme = $isName ? $this->themes->resolve($name) : null;
        } catch (ThemeConfigError $e) {
            $this->error(self::text($e->getMessage()));
            return self::FAILURE;
        }
        if ($theme === null) {
            $this->error(sprintf('There is no theme "%s" in themes/.', self::text($name)));
            return self::FAILURE;
        }

        $result = ($this->check)()->check($theme->dir, $theme->version === null ? null : $name);
        $this->line(implode(', ', [
            self::count($result->counts['templates'], 'template'),
            self::count($result->counts['stylesheets'], 'stylesheet'),
            self::count($result->counts['fonts'], 'font'),
        ]));
        $place = static fn (ThemeProblem $p): string => "{$p->file}:{$p->line} {$p->message}";
        $this->section('Stops the site using this theme:', array_map($place, $result->stops));
        $this->section(
            'Stops the site using this theme once the page cache is on (RENDER_CACHE_ENABLED is off now):',
            array_map($place, $result->stopsWithPageCache),
        );
        $this->section(
            'Could not be checked (the site uses the theme without them):',
            array_map($place, $result->unread),
        );
        $this->section(
            'Template rules (these do not take a copied theme off the site):',
            array_map($place, $result->templateProblems()),
        );
        $this->section(
            'CSS to look at (these do not stop the site using the theme):',
            array_map($place, $result->warnings),
        );
        $this->section('Worth knowing:', array_map($place, $result->notices));
        $this->section("Runs in your visitors' browsers (what could be found):", array_map(
            static fn (array $s): string => "{$s['file']}:{$s['line']} {$s['what']}",
            $result->scripts,
        ));
        $this->section('Not checked, because the template rules never allow them:', $result->diskOnly);

        if (!$result->passes()) {
            $this->error(sprintf(
                'Theme "%s" has %s.%s',
                $name,
                self::count(count($result->problems), 'problem'),
                $result->stops === [] ? ' It keeps its card on the Appearance page.' : '',
            ));
            return self::FAILURE;
        }
        $this->success(sprintf('Theme "%s" passes.', $name));
        return self::SUCCESS;
    }

    /** @param list<string> $lines */
    private function section(string $title, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $this->line();
        $this->line($title);
        foreach ($lines as $line) {
            $this->line('  ' . self::text($line));
        }
    }

    private static function count(int $number, string $what): string
    {
        return "{$number} {$what}" . ($number === 1 ? '' : 's');
    }

    /** The theme's own words, on one line and with nothing in them the terminal would act on. */
    private static function text(string $text): string
    {
        return OutputFormatter::escape((string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $text));
    }
}
