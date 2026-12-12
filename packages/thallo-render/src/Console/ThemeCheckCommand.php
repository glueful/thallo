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
use Thallo\Render\Themes\Check\ThemeProblem;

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
    /** @param \Closure(): ThemeCheck $check */
    public function __construct(
        private readonly \Closure $check,
        private readonly string $appThemesDir,
        private readonly string $packThemesDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme: a folder in themes/, or default');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');
        $dir = ($name === 'default' ? $this->packThemesDir : $this->appThemesDir) . '/' . $name;
        if (preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $name) !== 1 || !is_dir($dir)) {
            $this->error(sprintf('There is no theme "%s" in themes/.', self::text($name)));
            return self::FAILURE;
        }

        $result = ($this->check)()->check($dir);
        $this->line(implode(', ', [
            self::count($result->counts['templates'], 'template'),
            self::count($result->counts['stylesheets'], 'stylesheet'),
            self::count($result->counts['fonts'], 'font'),
        ]));
        $place = static fn (ThemeProblem $p): string => "{$p->file}:{$p->line} {$p->message}";
        $this->section('Problems:', array_map($place, $result->problems));
        $this->section('Worth knowing:', array_map($place, $result->notices));
        $this->section("Runs in your visitors' browsers (what could be found):", array_map(
            static fn (array $s): string => "{$s['file']}:{$s['line']} {$s['what']}",
            $result->scripts,
        ));
        $this->section('Not checked, because the template rules never allow them:', $result->diskOnly);

        if (!$result->passes()) {
            $this->error(sprintf('Theme "%s" has %s.', $name, self::count(count($result->problems), 'problem')));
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
