<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Console command to check that a project and the environment are ready for JoRobo
 *
 * @since  __DEPLOY_VERSION__
 */
class DoctorCommand extends Command
{
    /**
     * PHP extensions JoRobo always needs
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private const REQUIRED_EXTENSIONS = ['dom', 'simplexml', 'zip'];

    /**
     * PHP extensions that are only needed for a deploy target
     *
     * @var    array<string, string>
     *
     * @since  __DEPLOY_VERSION__
     */
    private const TARGET_EXTENSIONS = ['release' => 'curl', 'ftp' => 'ftp'];

    /**
     * Placeholders that JoRobo replaces itself when it uses a value
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private const RUNTIME_PLACEHOLDERS = ['##YEAR##', '##DATE##'];

    /**
     * The project root
     *
     * @var    string
     *
     * @since  __DEPLOY_VERSION__
     */
    private $root;

    /**
     * @var SymfonyStyle
     */
    private $io;

    /**
     * Number of failed checks
     *
     * @var    integer
     *
     * @since  __DEPLOY_VERSION__
     */
    private $errors = 0;

    /**
     * Number of warnings
     *
     * @var    integer
     *
     * @since  __DEPLOY_VERSION__
     */
    private $warnings = 0;

    /**
     * Constructor
     *
     * @param   string|null  $root  The project root, defaults to JPATH_ROOT
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(?string $root = null)
    {
        $this->root = $root ?? JPATH_ROOT;

        parent::__construct();
    }

    /**
     * Configure the command.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function configure(): void
    {
        $this->setName('doctor')
            ->setDescription('Check the PHP setup and the jorobo.ini of the project.')
            ->setHelp(
                'Checks the required PHP extensions, the jorobo.ini, placeholders that still have to be replaced'
                . ' and whether symlinks can be created (needed by <info>robo map</info> and <info>robo build</info>).'
                . "\n" . 'Exits with 1 if a check failed. Warnings don\'t change the exit code.'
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
     * @since   __DEPLOY_VERSION__
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io       = new SymfonyStyle($input, $output);
        $this->errors   = 0;
        $this->warnings = 0;

        $this->io->title('JoRobo Doctor');

        $config = $this->checkConfiguration();
        $this->checkExtensions($config);
        $this->checkSymlinks();

        if ($this->errors) {
            $this->io->error(\sprintf('%d check(s) failed, %d warning(s).', $this->errors, $this->warnings));

            return Command::FAILURE;
        }

        $this->io->success($this->warnings ? \sprintf('No errors, %d warning(s).', $this->warnings) : 'Everything looks fine.');

        return Command::SUCCESS;
    }

    /**
     * Check the required and the target specific PHP extensions
     *
     * @param   array|null  $config  The parsed jorobo.ini, if available
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function checkExtensions(?array $config): void
    {
        $this->io->section('PHP extensions');

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            if (\extension_loaded($extension)) {
                $this->ok('ext-' . $extension);
            } else {
                $this->error('ext-' . $extension . ' is missing, JoRobo can\'t build packages without it');
            }
        }

        $targets = array_filter(explode(' ', strtolower(trim((string) ($config['target'] ?? '')))));

        foreach (self::TARGET_EXTENSIONS as $target => $extension) {
            if (!\in_array($target, $targets, true)) {
                continue;
            }

            if (\extension_loaded($extension)) {
                $this->ok('ext-' . $extension . ' (for the ' . $target . ' target)');
            } else {
                $this->error('ext-' . $extension . ' is missing, the ' . $target . ' target needs it');
            }
        }
    }

    /**
     * Check the jorobo.ini
     *
     * @return  array|null  The parsed configuration, or null if there is none
     *
     * @since   __DEPLOY_VERSION__
     */
    private function checkConfiguration(): ?array
    {
        $this->io->section('Configuration');

        $file = $this->root . '/jorobo.ini';

        if (!is_file($file)) {
            if (!is_file($this->root . '/jorobo.dist.ini')) {
                $this->error('Neither jorobo.ini nor jorobo.dist.ini found in ' . $this->root . '. Run "vendor/bin/jorobo init" first.');

                return null;
            }

            $this->warning('jorobo.ini not found, checking jorobo.dist.ini. Copy it to jorobo.ini; "robo map" and "robo bump" don\'t do that for you.');
            $file = $this->root . '/jorobo.dist.ini';
        }

        $config = @parse_ini_file($file, true);

        if ($config === false) {
            $error = error_get_last();
            $this->error(basename($file) . ' can\'t be parsed: ' . ($error['message'] ?? 'unknown error'));

            return null;
        }

        $this->ok(basename($file) . ' found');

        foreach (['extension', 'version', 'source'] as $key) {
            if (!isset($config[$key]) || !\is_string($config[$key]) || trim($config[$key]) === '') {
                $this->error(basename($file) . ': "' . $key . '" is not set');
            }
        }

        if (isset($config['source']) && \is_string($config['source']) && $config['source'] !== '' && !is_dir($this->root . '/' . $config['source'])) {
            $this->error('The source folder "' . $config['source'] . '" does not exist');
        }

        $this->checkPlaceholders($config, basename($file));

        return $config;
    }

    /**
     * Report values that still contain ##…## placeholders
     *
     * Placeholders in the main section break the build, so they are errors. In the other sections they only
     * affect an optional feature, so they are warnings.
     *
     * @param   array   $config  The parsed configuration
     * @param   string  $file    The file name for the messages
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function checkPlaceholders(array $config, string $file): void
    {
        $found = false;

        foreach ($config as $key => $value) {
            $values  = \is_array($value) ? $value : [$key => $value];
            $section = \is_array($value) ? $key : null;

            foreach ($values as $name => $text) {
                $text = str_replace(self::RUNTIME_PLACEHOLDERS, '', (string) $text);

                if (!preg_match_all('/##+[A-Za-z0-9_]+##+/', $text, $matches)) {
                    continue;
                }

                $found   = true;
                $message = $file . ': ' . ($section ? '[' . $section . '] ' : '') . $name . ' still contains '
                    . implode(', ', array_unique($matches[0]));

                if ($section === null) {
                    $this->error($message);
                } else {
                    $this->warning($message);
                }
            }
        }

        if (!$found) {
            $this->ok('No unreplaced placeholders');
        }
    }

    /**
     * Check whether symlinks can be created
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function checkSymlinks(): void
    {
        $this->io->section('Symlinks');

        if ($this->canSymlink()) {
            $this->ok('Symlinks can be created');

            return;
        }

        $hint = '\\' === \DIRECTORY_SEPARATOR
            ? ' On Windows, enable Developer Mode or use an elevated shell.'
            : '';

        $this->warning('Symlinks can\'t be created, so "robo map" and the dist/current link of "robo build" won\'t work.' . $hint);
    }

    /**
     * Try to create a symlink in the temp folder
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function canSymlink(): bool
    {
        $target = sys_get_temp_dir() . '/jorobo-doctor-' . uniqid();
        $link   = $target . '-link';

        if (!@mkdir($target)) {
            return false;
        }

        $result = @symlink($target, $link);

        if ($result) {
            // A directory symlink is removed with rmdir() on Windows and unlink() elsewhere
            @unlink($link) || @rmdir($link);
        }

        @rmdir($target);

        return $result;
    }

    /**
     * @param   string  $message  The message
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function ok(string $message): void
    {
        $this->io->writeln(' <info>[OK]</info>    ' . $message);
    }

    /**
     * @param   string  $message  The message
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function warning(string $message): void
    {
        $this->warnings++;
        $this->io->writeln(' <comment>[WARN]</comment>  ' . $message);
    }

    /**
     * @param   string  $message  The message
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function error(string $message): void
    {
        $this->errors++;
        $this->io->writeln(' <error>[ERROR]</error> ' . $message);
    }
}
