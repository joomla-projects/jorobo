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

/**
 * Console command to initialise a repo for JoRobo
 *
 * @since  1.0
 */
class InitCommand extends Command
{
    /**
     * @var SymfonyStyle
     */
    protected $io;

    /**
     * The optional features init can set up
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private const FEATURES = ['codestyle', 'gitignore', 'phpstan', 'tests'];

    /**
     * Configure the command.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    protected function configure(): void
    {
        $this->setName('init')
            ->setDescription('Initialise a folder as a Joomla extension repository.')
            ->addOption(
                'skip',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Optional feature to leave out without asking (' . implode(', ', self::FEATURES) . '). Can be repeated or comma-separated.'
            )
            ->setHelp(
                'Without <info>--no-interaction</info>, init asks which optional features to set up.' . "\n"
                . 'With <info>--no-interaction</info> (<info>-n</info>) it asks nothing and sets up all features except the ones passed to <info>--skip</info>, e.g.' . "\n\n"
                . '  <info>vendor/bin/jorobo init -n --skip=phpstan,tests</info>'
            )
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
        $io->title('JoRobo Init');
        $io->info('Initialising folder for a Joomla extension');
        $this->io = $io;

        if (is_dir(JPATH_ROOT) && !is_file(JPATH_ROOT . '/composer.json')) {
            $io->error('The script is run from an unknown place and can\'t reliably find the root path of the repository. The discovered path was ' . JPATH_ROOT);

            return Command::FAILURE;
        }

        $skip = [];

        foreach ($input->getOption('skip') as $value) {
            $skip = array_merge($skip, array_filter(array_map('trim', explode(',', strtolower($value)))));
        }

        $unknown = array_diff($skip, self::FEATURES);

        if ($unknown) {
            $io->error('Unknown feature(s) for --skip: ' . implode(', ', $unknown) . '. Valid features are: ' . implode(', ', self::FEATURES) . '.');

            return Command::FAILURE;
        }

        // Do we initialise with all features? Only ask when the user hasn't chosen already.
        $all = $skip ? 'no' : $io->ask('Do you want to initialise with all options? (JoRobo, gitignore, codestyle, phpstan, tests)', 'yes');

        $wants = function (string $feature, string $question) use ($io, $skip, $all): bool {
            if (\in_array($feature, $skip, true)) {
                return false;
            }

            return $all == 'yes' || $io->ask($question, 'yes') === 'yes';
        };

        if (!$input->isInteractive()) {
            $io->note('Running without interaction. Setting up: ' . (implode(', ', array_diff(self::FEATURES, $skip)) ?: 'JoRobo only'));
        }

        if (!is_dir(JPATH_ROOT . '/src')) {
            $io->writeln('Creating /src folder');
            mkdir(JPATH_ROOT . '/src');
        }

        $io->writeln('Setting up JoRobo');
        $this->copy(JOROBO_ROOT . '/assets/init/RoboFile.php', JPATH_ROOT . '/RoboFile.php');
        $this->copy(JOROBO_ROOT . '/assets/init/jorobo.dist.ini', JPATH_ROOT . '/jorobo.dist.ini');

        if ($wants('codestyle', 'Want to add codestyle checks?')) {
            $io->writeln('Setting up codestyle checks');
            $this->copy(JOROBO_ROOT . '/assets/init/.editorconfig', JPATH_ROOT . '/.editorconfig');
            $this->copy(JOROBO_ROOT . '/assets/init/.php-cs-fixer.dist.php', JPATH_ROOT . '/.php-cs-fixer.dist.php');
            $this->copy(JOROBO_ROOT . '/assets/init/ruleset.xml', JPATH_ROOT . '/ruleset.xml');

            exec('cd ' . JPATH_ROOT . ' && composer require --dev squizlabs/php_codesniffer friendsofphp/php-cs-fixer');
        }

        if ($wants('gitignore', 'Want to add gitignore file?')) {
            $io->writeln('Setting up gitignore');
            $this->copy(JOROBO_ROOT . '/assets/init/.gitignore', JPATH_ROOT . '/.gitignore');
        }

        if ($wants('phpstan', 'Want to add phpstan static code analysis?')) {
            $io->writeln('Setting up phpstan');
            $this->copy(JOROBO_ROOT . '/assets/init/phpstan.neon', JPATH_ROOT . '/phpstan.neon');

            exec('cd ' . JPATH_ROOT . ' && composer require --dev phpstan/phpstan phpstan/phpstan-deprecation-rules');
        }

        if ($wants('tests', 'Want to add phpunit tests?')) {
            $io->writeln('Setting up phpunit');
            $this->copy(JOROBO_ROOT . '/assets/init/phpunit.xml.dist', JPATH_ROOT . '/phpunit.xml.dist');

            exec('cd ' . JPATH_ROOT . ' && composer require --dev phpunit/phpunit');
        }

        return Command::SUCCESS;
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
}
