<?php

declare(strict_types=1);

namespace Thallo\Render\Console;

use Glueful\Console\BaseCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Thallo\Contracts\ThemeBlocks\RepairResult;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Render\Themes\ThemeText;

/**
 * `render:theme:blocks <name>` — brings a live theme's blocks to every active workspace that has it live, as the
 * scheduled repair does. `--dry-run` shows the plan and writes nothing; `--restore-deleted` brings back blocks of
 * the theme that the owner deleted. Exits 1 when a workspace has a conflict or could not be repaired.
 */
#[AsCommand(
    name: 'render:theme:blocks',
    description: "Bring a live theme's blocks to the workspaces that have it live.",
)]
final class ThemeBlocksCommand extends BaseCommand
{
    public function __construct(private readonly ThemeBlockRepairs $repairs)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'The theme, by its name');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would change, and change nothing');
        $this->addOption('restore-deleted', null, InputOption::VALUE_NONE, "Bring back the theme's deleted blocks");
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');
        $dryRun = (bool) $input->getOption('dry-run');
        $results = $this->repairs->everywhere($name, (bool) $input->getOption('restore-deleted'), $dryRun);
        if ($results === []) {
            $output->writeln(sprintf('No active workspace has the theme "%s" live.', ThemeText::plain($name)));
            return self::SUCCESS;
        }
        $failed = false;
        foreach ($results as $workspace => $result) {
            $where = $workspace === '' ? 'This site' : "Workspace {$workspace}";
            foreach (self::lines($result, $dryRun) as $line) {
                $output->writeln("{$where}: " . ThemeText::plain($line));
            }
            // Busy and waiting are not done either: a deploy script must not take them for done.
            $failed = $failed || $result->conflicts !== [] || $result->waiting
                || in_array($result->skipped, ['failed', 'busy'], true);
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<string> */
    private static function lines(RepairResult $result, bool $dryRun): array
    {
        if ($result->skipped === 'failed') {
            return ['could not be repaired: ' . $result->error];
        }
        if ($result->skipped === 'busy') {
            return ['another change of theme is running. Try again.'];
        }
        if ($result->waiting) {
            return ['a block migration runs or has failed. Finish it in Settings › Block types, then try again.'];
        }
        $lines = [];
        foreach ($result->conflicts as $conflict) {
            $lines[] = "{$conflict['block']} conflicts with {$conflict['with']}. {$conflict['why']}";
        }
        if ($lines !== []) {
            return [...$lines, 'Nothing was changed here.'];
        }
        $verb = $dryRun ? ['would add', 'would change'] : ['added', 'changed'];
        foreach ([[$result->added, $verb[0]], [$result->changed, $verb[1]]] as [$slugs, $did]) {
            if ($slugs !== []) {
                $lines[] = "{$did} " . implode(', ', $slugs) . '.';
            }
        }
        return $lines === [] ? ['nothing to do.'] : $lines;
    }
}
