<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use Joomla\Jorobo\Command\CICommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class CICommandTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // bin/jorobo defines these constants; the command reads the project root from them.
        if (!\defined('JPATH_ROOT')) {
            \define('JPATH_ROOT', sys_get_temp_dir() . '/jorobo-command-test');
        }

        if (!\defined('JOROBO_ROOT')) {
            \define('JOROBO_ROOT', \dirname(__DIR__, 3));
        }
    }

    protected function setUp(): void
    {
        (new Filesystem())->remove(JPATH_ROOT);
        mkdir(JPATH_ROOT, 0777, true);
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/foo"}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(JPATH_ROOT);
    }

    /**
     * @param   bool  $installed  Whether actionlint is "installed" (the fake one from the fixtures)
     */
    private function runCi(bool $installed, array $input = [], array $answers = ['github']): CommandTester
    {
        $command = new class ($installed) extends CICommand {
            public function __construct(private bool $installed)
            {
                parent::__construct();
            }

            protected function getActionlintCommand(): ?array
            {
                return $this->installed
                    ? [PHP_BINARY, JOROBO_ROOT . '/tests/fixtures/fake-actionlint/actionlint.php']
                    : null;
            }
        };

        $tester = new CommandTester($command);
        $tester->setInputs($answers);
        $tester->execute($input);

        return $tester;
    }

    public function testCopiedWorkflowIsValidated(): void
    {
        $tester = $this->runCi(true);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertFileExists(JPATH_ROOT . '/.github/workflows/ci.yml');
        $this->assertSame('-no-color' . "\n" . '.github/workflows/ci.yml', str_replace('\\', '/', file_get_contents(JPATH_ROOT . '/actionlint-args.txt')));
        $this->assertStringContainsString('actionlint found no problems', $tester->getDisplay());
    }

    public function testProblemsFailTheCommand(): void
    {
        // An existing workflow is not overwritten, but it is what ends up in the project, so it is checked
        mkdir(JPATH_ROOT . '/.github/workflows', 0777, true);
        file_put_contents(JPATH_ROOT . '/.github/workflows/ci.yml', "BROKEN\n");

        $tester = $this->runCi(true);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('something is broken', $tester->getDisplay());
    }

    public function testCheckIsSkippedWithoutActionlint(): void
    {
        $tester = $this->runCi(false);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileExists(JPATH_ROOT . '/.github/workflows/ci.yml');
        $this->assertStringContainsString('actionlint is not installed', $tester->getDisplay());
    }

    public function testGitlabIsNotValidated(): void
    {
        $tester = $this->runCi(true, [], ['gitlab']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileExists(JPATH_ROOT . '/.gitlab-ci.yml');
        $this->assertFileDoesNotExist(JPATH_ROOT . '/actionlint-args.txt');
    }

    public function testCheckOptionOnlyValidatesExistingWorkflows(): void
    {
        mkdir(JPATH_ROOT . '/.github/workflows', 0777, true);
        file_put_contents(JPATH_ROOT . '/.github/workflows/release.yaml', "on: push\n");

        $tester = $this->runCi(true, ['--check' => true], []);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertFileDoesNotExist(JPATH_ROOT . '/.github/workflows/ci.yml');
        $this->assertStringContainsString('release.yaml', file_get_contents(JPATH_ROOT . '/actionlint-args.txt'));
    }

    public function testCheckOptionFailsWithoutWorkflows(): void
    {
        $tester = $this->runCi(true, ['--check' => true], []);

        $this->assertSame(1, $tester->getStatusCode());
    }
}
