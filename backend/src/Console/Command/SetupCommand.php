<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Container\EntityManagerAwareTrait;
use App\Container\EnvironmentAwareTrait;
use App\Container\SettingsAwareTrait;
use App\Entity\Repository\StorageLocationRepository;
use App\Radio\StereoTool;
use App\Radio\StereoToolInstaller;
use App\Service\AzuraCastCentral;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'azuracast:setup',
    description: 'Run all general MCast setup steps.',
)]
final class SetupCommand extends CommandAbstract
{
    use EntityManagerAwareTrait;
    use EnvironmentAwareTrait;
    use SettingsAwareTrait;

    public function __construct(
        private readonly AzuraCastCentral $acCentral,
        private readonly StorageLocationRepository $storageLocationRepo
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('update', null, InputOption::VALUE_NONE)
            ->addOption('load-fixtures', null, InputOption::VALUE_NONE)
            ->addOption('release', null, InputOption::VALUE_NONE)
            ->addOption('init', null, InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $update = (bool)$input->getOption('update');
        $loadFixtures = (bool)$input->getOption('load-fixtures');
        $isInit = (bool)$input->getOption('init');

        if ($isInit) {
            $update = true;
            $loadFixtures = false;
        }

        if (!$update && !$this->environment->isProduction()) {
            $loadFixtures = true;
        }

        // Header display
        if ($isInit) {
            $io->title(__('MCast Initializing...'));
        } else {
            $io->title(__('MCast Setup'));
            $io->writeln(
                __('Welcome to MCast. Please wait while some key dependencies of MCast are set up...')
            );
            $io->newLine();
        }

        $io->section(__('Running Database Migrations'));

        $migrateExit = $this->runCommand(
            $output,
            'azuracast:setup:migrate'
        );

        if (0 !== $migrateExit) {
            $io->error(sprintf('Database migrations failed with exit code %d.', $migrateExit));
            return $migrateExit;
        }

        // Reset DBAL connection after DDL migrations: MariaDB implicitly commits DDL,
        // which can leave Doctrine DBAL with a stale transactionNestingLevel and trigger
        // "1305 SAVEPOINT DOCTRINE_2/3 does not exist" on the next flush().
        $this->em->clear();
        $this->em->getConnection()->close();

        $io->newLine();
        $io->section(__('Reload System Data'));

        $this->runCommand($output, 'cache:clear');

        // Ensure default storage locations exist.
        $this->storageLocationRepo->createDefaultStorageLocations();

        $io->newLine();

        if ($loadFixtures) {
            $io->section(__('Installing Data Fixtures'));

            $this->runCommand($output, 'azuracast:setup:fixtures');
            $io->newLine();
        }

        $io->section(__('Ensuring Stereo Tool Audio Processor'));

        if (!StereoTool::isInstalled()) {
            try {
                $installedPath = StereoToolInstaller::installOfficialBinary();
                $io->writeln(sprintf('Stereo Tool installed successfully: %s', $installedPath));
            } catch (\Throwable $e) {
                $io->warning(
                    'Could not auto-install Stereo Tool binary during setup: ' . $e->getMessage()
                );
            }
        } else {
            $io->writeln(sprintf('Stereo Tool already installed (%s).', StereoTool::getVersion() ?? 'OK'));
        }

        $io->newLine();
        $io->section(__('Refreshing All Stations'));

        $this->runCommand($output, 'azuracast:station-queues:clear');

        $restartArgs = [];
        if ($this->environment->isDocker()) {
            $restartArgs['--no-supervisor-restart'] = true;
        }

        $this->runCommand(
            $output,
            'azuracast:radio:restart',
            $restartArgs
        );

        if ($isInit) {
            $io->success('App initialization completed successfully.');
            return 0;
        }

        // Update system setting logging when updates were last run.
        $settings = $this->readSettings();
        $settings->update_results = null;

        $this->writeSettings($settings);

        if ($update) {
            $io->success(
                [
                    __('MCast is now updated to the latest version!'),
                ]
            );
        } else {
            $publicIp = $this->acCentral->getIp(false);

            /** @noinspection HttpUrlsUsage */
            $io->success(
                [
                    __('MCast installation complete!'),
                    sprintf(
                        __('Visit %s to complete setup.'),
                        'http://' . $publicIp
                    ),
                ]
            );
        }

        return 0;
    }
}
