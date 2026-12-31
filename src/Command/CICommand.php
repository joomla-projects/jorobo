<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2025 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Console command to initialise a repo for JoRobo
 *
 * @since  1.0
 */
class CICommand extends Command
{
    /**
     * @var SymfonyStyle
     */
    protected $io;

    /**
     * Configure the command.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    protected function configure(): void
    {
        $this->setName('ci')
            ->setDescription('Add automatic CI setup to project.')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Only validate the GitHub workflows in .github/workflows with actionlint, don\'t copy anything.')
        ;
    }

    /**
     * Internal function to execute the command.
     *
     * @param   InputInterface   $input   The input to inject into the command.
     * @param   OutputInterface  $output  The output to inject into the command.
     *
     * @return  integer  The command exit code
     *
     * @since   1.0.0
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('JoRobo CI');
        $io->info('Adding CI for project');
        $this->io = $io;

        if (is_dir(JPATH_ROOT) && !is_file(JPATH_ROOT . '/composer.json')) {
            $io->error('The script is run from an unknown place and can\'t reliably find the root path of the repository. The discovered path was ' . JPATH_ROOT);

            return Command::FAILURE;
        }

        if ($input->getOption('check')) {
            $workflows = array_merge(
                glob(JPATH_ROOT . '/.github/workflows/*.yml') ?: [],
                glob(JPATH_ROOT . '/.github/workflows/*.yaml') ?: []
            );

            if (!$workflows) {
                $io->error('No GitHub workflows found in ' . JPATH_ROOT . '/.github/workflows');

                return Command::FAILURE;
            }

            return $this->validateWorkflows($workflows);
        }

        // Do we initialise with all features?
        $type = $io->choice('For which platform do you want to add a CI setup?', ['github', 'gitlab'], 'github');

        $this->recurseCopy(JOROBO_ROOT . '/assets/ci/' . $type, JPATH_ROOT);

        if ($type !== 'github') {
            $io->note('There is no local validator for the GitLab CI configuration, skipping the check.');

            return Command::SUCCESS;
        }

        // Validate the workflows we just copied (or that already existed under the same name)
        $workflows = [];

        foreach (glob(JOROBO_ROOT . '/assets/ci/github/.github/workflows/*.yml') ?: [] as $file) {
            $workflows[] = JPATH_ROOT . '/.github/workflows/' . basename($file);
        }

        return $this->validateWorkflows($workflows);
    }

    /**
     * Validate GitHub workflow files with actionlint, if it is installed
     *
     * @param   string[]  $workflows  The workflow files
     *
     * @return  integer  The command exit code
     *
     * @since   __DEPLOY_VERSION__
     */
    private function validateWorkflows(array $workflows): int
    {
        $actionlint = $this->getActionlintCommand();

        if ($actionlint === null) {
            $this->io->note(
                'actionlint is not installed, skipping the workflow check. '
                . 'Install it from https://github.com/rhysd/actionlint and run "vendor/bin/jorobo ci --check".'
            );

            return Command::SUCCESS;
        }

        $relative = [];

        foreach ($workflows as $workflow) {
            $relative[] = ltrim(substr($workflow, \strlen(JPATH_ROOT)), '/\\');
        }

        $process = new Process(array_merge($actionlint, ['-no-color'], $relative), JPATH_ROOT);
        $process->run();

        if ($process->isSuccessful()) {
            $this->io->success('actionlint found no problems in ' . implode(', ', $relative));

            return Command::SUCCESS;
        }

        $this->io->writeln($process->getOutput() . $process->getErrorOutput());
        $this->io->error('actionlint reported problems in the workflow(s).');

        return Command::FAILURE;
    }

    /**
     * Get the command to run actionlint
     *
     * @return  string[]|null  The command, or null if actionlint isn't installed
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getActionlintCommand(): ?array
    {
        $path = (new ExecutableFinder())->find('actionlint');

        return $path === null ? null : [$path];
    }

    /**
     * Helper function to cleanup paths before copying files
     *
     * @param   string  $src Source file to copy from
     * @param   string  $dst Destination file to copy to
     *
     * @return bool
     */
    private function copy($src, $dst)
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            $src = strtr($src, '/', '\\');
            $dst = strtr($dst, '/', '\\');
        }

        if (is_file($dst)) {
            $this->io->note('File already exists: ' . $dst);

            return false;
        }

        return copy($src, $dst);
    }

    private function recurseCopy($src, $dst)
    {
        $dir = opendir($src);
        if (!is_dir($dst)) {
            mkdir($dst);
        }

        while (false !== ($file = readdir($dir))) {
            if (($file != '.') && ($file != '..')) {
                if (is_dir($src . '/' . $file)) {
                    $this->recurseCopy($src . '/' . $file, $dst . '/' . $file);
                } else {
                    $this->copy($src . '/' . $file, $dst . '/' . $file);
                }
            }
        }
        closedir($dir);
    }
}
