<?php

declare(strict_types=1);

namespace TlaPlusPhp\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A Symfony/Laravel-compatible console command that downloads, locates, and runs
 * the official tlc.jar tool on raw .tla files. Handles background process
 * execution and surfaces outputs cleanly.
 */
#[AsCommand(name: 'tlc:run', description: 'Run the Java TLC model checker on a .tla specification file.')]
final class TlcWrapperCommand extends Command
{
    private const DEFAULT_TLC_VERSION = '2.15';
    private const TLC_DOWNLOAD_BASE = 'https://github.com/tlaplus/tlaplus/releases/download/';

    public function __construct(
        private readonly string $tlcJarPath = '',
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('spec', InputArgument::REQUIRED, 'Path to the .tla specification file.')
            ->addOption('tlc-jar', null, InputOption::VALUE_REQUIRED, 'Path to a local tlc.jar file.')
            ->addOption('tlc-version', null, InputOption::VALUE_REQUIRED, 'TLC version to download if no local jar is found.', self::DEFAULT_TLC_VERSION)
            ->addOption('workers', null, InputOption::VALUE_REQUIRED, 'Number of TLC workers (-workers).', '1')
            ->addOption('depth', null, InputOption::VALUE_REQUIRED, 'Maximum depth (-depth).', null)
            ->addOption('generate', null, InputOption::VALUE_REQUIRED, 'Generate states up to this level (-generate).', null)
            ->addOption('config', null, InputOption::VALUE_REQUIRED, 'Path to a TLC configuration file (-config).', null)
            ->addOption('no-download', null, InputOption::VALUE_NONE, 'Do not attempt to download tlc.jar if missing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $spec = $input->getArgument('spec');

        if (! file_exists($spec)) {
            $io->error(sprintf('Specification file not found: %s', $spec));

            return 1;
        }

        $tlcJar = $this->resolveTlcJar($io, $input);

        if ($tlcJar === null) {
            $io->error('Could not locate or download tlc.jar. Use --tlc-jar or --no-download.');

            return 1;
        }

        $command = $this->buildJavaCommand($tlcJar, $spec, $input);

        $io->note(sprintf('Running: %s', implode(' ', $command)));

        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            sys_get_temp_dir(),
        );

        if (! is_resource($process)) {
            $io->error('Failed to start the TLC process.');

            return 1;
        }

        // Stream stdout and stderr in real time.
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);

        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $status = proc_close($process);

        if ($stdout !== false && '' !== trim($stdout)) {
            $io->text($stdout);
        }

        if ($stderr !== false && '' !== trim($stderr)) {
            $io->error($stderr);
        }

        if ($status !== 0) {
            $io->error(sprintf('TLC exited with status %d.', $status));

            return $status;
        }

        $io->success('TLC model checking completed successfully.');

        return 0;
    }

    private function resolveTlcJar(SymfonyStyle $io, InputInterface $input): ?string
    {
        $explicit = $input->getOption('tlc-jar') ?: $this->tlcJarPath;

        if ($explicit !== '' && file_exists($explicit)) {
            return $explicit;
        }

        if ($input->getOption('no-download')) {
            return null;
        }

        $version = $input->getOption('tlc-version');
        $downloadUrl = self::TLC_DOWNLOAD_BASE . 'v' . $version . '/tlc-' . $version . '-jar-with-dependencies.jar';
        $targetDir = sys_get_temp_dir() . '/tla-plus-php';
        $target = $targetDir . '/tlc-' . $version . '.jar';

        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        if (! file_exists($target)) {
            $io->note(sprintf('Downloading TLC %s...', $version));

            $success = @copy($downloadUrl, $target);

            if (! $success) {
                $io->warning(sprintf('Failed to download TLC from %s', $downloadUrl));

                return null;
            }

            $io->success(sprintf('Downloaded TLC to %s', $target));
        }

        return $target;
    }

    /**
     * @return string[]
     */
    private function buildJavaCommand(string $tlcJar, string $spec, InputInterface $input): array
    {
        $command = ['java', '-jar', $tlcJar];

        $workers = $input->getOption('workers');
        if ($workers !== null && $workers !== '') {
            $command[] = '-workers';
            $command[] = (string) $workers;
        }

        $depth = $input->getOption('depth');
        if ($depth !== null && $depth !== '') {
            $command[] = '-depth';
            $command[] = (string) $depth;
        }

        $generate = $input->getOption('generate');
        if ($generate !== null && $generate !== '') {
            $command[] = '-generate';
            $command[] = (string) $generate;
        }

        $config = $input->getOption('config');
        if ($config !== null && $config !== '') {
            $command[] = '-config';
            $command[] = $config;
        }

        $command[] = $spec;

        return $command;
    }
}
