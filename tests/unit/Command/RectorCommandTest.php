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

    use Joomla\Jorobo\Command\RectorCommand;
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

    class RectorCommandTest extends TestCase
    {
        private const RECTOR_ASSET = '/vendor/joomla-projects/jrector/assets/rector.php';

        protected function setUp(): void
        {
            if (strpos(JPATH_ROOT, sys_get_temp_dir()) !== 0) {
                $this->markTestSkipped('JPATH_ROOT does not point to a temporary folder');
            }

            $fs = new Filesystem();
            $fs->remove(JPATH_ROOT);
            $fs->mkdir(JPATH_ROOT);
            file_put_contents(JPATH_ROOT . '/composer.json', '{}');

            // What composer would install from joomla-projects/jrector
            $fs->dumpFile(JPATH_ROOT . self::RECTOR_ASSET, '<?php // default rector config');

            $GLOBALS['jorobo_test_exec_calls'] = [];
        }

        protected function tearDown(): void
        {
            (new Filesystem())->remove(JPATH_ROOT);
        }

        private function runRector(): CommandTester
        {
            $tester = new CommandTester(new RectorCommand());
            $tester->execute([]);

            return $tester;
        }

        public function testRectorAndTheJoomlaRulesAreRequired(): void
        {
            $tester = $this->runRector();

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());

            $calls = implode("\n", $GLOBALS['jorobo_test_exec_calls']);

            foreach (['rector/rector', 'joomla-projects/jrector', 'joomla-projects/typehints'] as $package) {
                $this->assertStringContainsString($package, $calls);
            }
        }

        public function testDefaultRectorConfigIsCopied(): void
        {
            $tester = $this->runRector();

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertFileEquals(JPATH_ROOT . self::RECTOR_ASSET, JPATH_ROOT . '/rector.php');
        }

        public function testExistingRectorConfigIsKept(): void
        {
            file_put_contents(JPATH_ROOT . '/rector.php', '<?php // my own rector config');

            $tester = $this->runRector();

            $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
            $this->assertSame('<?php // my own rector config', file_get_contents(JPATH_ROOT . '/rector.php'));
            $this->assertStringContainsString('rector.php already exists', $tester->getDisplay());
        }
    }
}
