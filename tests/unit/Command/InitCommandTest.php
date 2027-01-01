<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/*
 * The commands call exec() unqualified from their own namespace. PHP looks such calls up in the current namespace
 * before falling back to the global function, so the function below keeps the tests from running composer. It
 * records the commands in $GLOBALS['jorobo_test_exec_calls'] and reports success.
 */

namespace Joomla\Jorobo\Command {

    if (!\function_exists(__NAMESPACE__ . '\exec')) {
        function exec($command, &$output = null, &$result_code = null)
        {
            $GLOBALS['jorobo_test_exec_calls'][] = $command;
            $output                              = [];
            $result_code                         = 0;

            return '';
        }
    }
}

namespace Joomla\Jorobo\Tests\Command {

    use Joomla\Jorobo\Command\InitCommand;
    use PHPUnit\Framework\TestCase;
    use Symfony\Component\Console\Command\Command;
    use Symfony\Component\Console\Tester\CommandTester;
    use Symfony\Component\Filesystem\Filesystem;

    // The commands work on these constants, which bin/jorobo defines. Point the project root to a temporary folder.
    if (!\defined('JPATH_ROOT')) {
        \define('JPATH_ROOT', sys_get_temp_dir() . '/jorobo-command-' . getmypid());
    }

    if (!\defined('JOROBO_ROOT')) {
        \define('JOROBO_ROOT', \dirname(__DIR__, 3));
    }

    class InitCommandTest extends TestCase
    {
        private const ALL_FILES = [
            '.editorconfig',
            '.gitignore',
            '.php-cs-fixer.dist.php',
            'RoboFile.php',
            'jorobo.dist.ini',
            'phpstan.neon',
            'phpunit.xml.dist',
            'ruleset.xml',
        ];

        protected function setUp(): void
        {
            if (strpos(JPATH_ROOT, sys_get_temp_dir()) !== 0) {
                $this->markTestSkipped('JPATH_ROOT does not point to a temporary folder');
            }

            $fs = new Filesystem();
            $fs->remove(JPATH_ROOT);
            $fs->mkdir(JPATH_ROOT);
            file_put_contents(JPATH_ROOT . '/composer.json', '{}');

            $GLOBALS['jorobo_test_exec_calls'] = [];
        }

        protected function tearDown(): void
        {
            (new Filesystem())->remove(JPATH_ROOT);
        }

        private function runInit(array $inputs): CommandTester
        {
            $tester = new CommandTester(new InitCommand());
            $tester->setInputs($inputs);
            $tester->execute([]);

            return $tester;
        }

        /**
         * All composer commands run by the command, joined to one string
         */
        private function composerCalls(): string
        {
            return implode("\n", $GLOBALS['jorobo_test_exec_calls']);
        }

        public function testFailsOutsideOfAComposerProject(): void
        {
            unlink(JPATH_ROOT . '/composer.json');

            $tester = $this->runInit(['yes']);

            $this->assertSame(Command::FAILURE, $tester->getStatusCode());
            $this->assertFileDoesNotExist(JPATH_ROOT . '/RoboFile.php');
            $this->assertSame([], $GLOBALS['jorobo_test_exec_calls']);
        }

        public function testAllOptionsCopyAllFiles(): void
        {
            $tester = $this->runInit(['yes']);

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertDirectoryExists(JPATH_ROOT . '/src');

            foreach (self::ALL_FILES as $file) {
                $this->assertFileEquals(JOROBO_ROOT . '/assets/init/' . $file, JPATH_ROOT . '/' . $file);
            }
        }

        public function testAllOptionsRequireTheDevelopmentTools(): void
        {
            $this->runInit(['yes']);

            $calls = $this->composerCalls();

            foreach (
                [
                    'squizlabs/php_codesniffer',
                    'friendsofphp/php-cs-fixer',
                    'phpstan/phpstan',
                    'phpstan/phpstan-deprecation-rules',
                    'phpunit/phpunit',
                ] as $package
            ) {
                $this->assertStringContainsString($package, $calls);
            }
        }

        public function testWithoutOptionsOnlyJoRoboIsSetUp(): void
        {
            $tester = $this->runInit(['no', 'no', 'no', 'no', 'no']);

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertDirectoryExists(JPATH_ROOT . '/src');
            $this->assertFileExists(JPATH_ROOT . '/RoboFile.php');
            $this->assertFileExists(JPATH_ROOT . '/jorobo.dist.ini');

            foreach (array_diff(self::ALL_FILES, ['RoboFile.php', 'jorobo.dist.ini']) as $file) {
                $this->assertFileDoesNotExist(JPATH_ROOT . '/' . $file);
            }

            $this->assertSame([], $GLOBALS['jorobo_test_exec_calls']);
        }

        public function testSelectedOptionsOnly(): void
        {
            // Not all options; codestyle yes, gitignore no, phpstan yes, phpunit no
            $this->runInit(['no', 'yes', 'no', 'yes', 'no']);

            $this->assertFileExists(JPATH_ROOT . '/.editorconfig');
            $this->assertFileExists(JPATH_ROOT . '/.php-cs-fixer.dist.php');
            $this->assertFileExists(JPATH_ROOT . '/ruleset.xml');
            $this->assertFileDoesNotExist(JPATH_ROOT . '/.gitignore');
            $this->assertFileExists(JPATH_ROOT . '/phpstan.neon');
            $this->assertFileDoesNotExist(JPATH_ROOT . '/phpunit.xml.dist');

            $calls = $this->composerCalls();
            $this->assertStringContainsString('friendsofphp/php-cs-fixer', $calls);
            $this->assertStringContainsString('phpstan/phpstan', $calls);
            $this->assertStringNotContainsString('phpunit/phpunit', $calls);
        }

        public function testExistingFilesAreKept(): void
        {
            file_put_contents(JPATH_ROOT . '/RoboFile.php', '<?php // my own RoboFile');

            $tester = $this->runInit(['yes']);

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertSame('<?php // my own RoboFile', file_get_contents(JPATH_ROOT . '/RoboFile.php'));
            $this->assertStringContainsString('File already exists', $tester->getDisplay());
        }

        public function testAnExistingSrcFolderIsKept(): void
        {
            mkdir(JPATH_ROOT . '/src');
            file_put_contents(JPATH_ROOT . '/src/existing.php', '<?php');

            $tester = $this->runInit(['yes']);

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertFileExists(JPATH_ROOT . '/src/existing.php');
        }
    }
}
