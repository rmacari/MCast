<?php

declare(strict_types=1);

namespace App\Console\Command\Setup;

use App\Console\Command\CommandAbstract;
use App\Radio\StereoTool;
use App\Radio\StereoToolInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(
    name: 'mcast:setup:stereo-tool',
    description: 'Install the official Thimeo Stereo Tool library if not already installed.'
)]
final class InstallStereoToolCommand extends CommandAbstract
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (StereoTool::isInstalled()) {
            $version = StereoTool::getVersion() ?? 'installed';
            $io->success(sprintf(__('Stereo Tool is already installed (%s).'), $version));
            return self::SUCCESS;
        }

        $io->writeln(__('Downloading and installing official Stereo Tool library (Thimeo)...'));

        try {
            $version = StereoToolInstaller::installOfficialBinary();
            $io->success(sprintf(__('Stereo Tool installed successfully (%s).'), $version));
            return self::SUCCESS;
        } catch (Throwable $e) {
            $io->error(sprintf(__('Failed to install Stereo Tool: %s'), $e->getMessage()));
            return self::FAILURE;
        }
    }
}
