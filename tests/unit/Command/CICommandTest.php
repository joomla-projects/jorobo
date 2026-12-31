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

class CICommandTest extends TestCase
{
    protected function setUp(): void
    {
        if (strpos(JPATH_ROOT, sys_get_temp_dir()) !== 0) {
            $this->markTestSkipped('JPATH_ROOT does not point to a temporary folder');
        }

        $fs = new Filesystem();
        $fs->remove(JPATH_ROOT);
        $fs->mkdir(JPATH_ROOT);
        file_put_contents(JPATH_ROOT . '/composer.json', '{}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(JPATH_ROOT);
    }

    private function runCi(array $inputs): CommandTester
    {
        $tester = new CommandTester(new CICommand());
        $tester->setInputs($inputs);
        $tester->execute([]);

        return $tester;
    }

    public function testFailsOutsideOfAComposerProject(): void
    {
        unlink(JPATH_ROOT . '/composer.json');

        $tester = $this->runCi(['github']);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertDirectoryDoesNotExist(JPATH_ROOT . '/.github');
    }

    public function testGithubWorkflowIsCopied(): void
    {
        $tester = $this->runCi(['github']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertFileEquals(
            JOROBO_ROOT . '/assets/ci/github/.github/workflows/ci.yml',
            JPATH_ROOT . '/.github/workflows/ci.yml'
        );
        $this->assertFileDoesNotExist(JPATH_ROOT . '/.gitlab-ci.yml');
    }

    public function testGithubIsTheDefault(): void
    {
        $tester = $this->runCi(['']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertFileExists(JPATH_ROOT . '/.github/workflows/ci.yml');
    }

    public function testGitlabPipelineIsCopied(): void
    {
        $tester = $this->runCi(['gitlab']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertFileEquals(JOROBO_ROOT . '/assets/ci/gitlab/.gitlab-ci.yml', JPATH_ROOT . '/.gitlab-ci.yml');
        $this->assertDirectoryDoesNotExist(JPATH_ROOT . '/.github');
    }

    public function testExistingFilesAreKept(): void
    {
        mkdir(JPATH_ROOT . '/.github/workflows', 0777, true);
        file_put_contents(JPATH_ROOT . '/.github/workflows/ci.yml', 'name: My own CI');

        $tester = $this->runCi(['github']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertSame('name: My own CI', file_get_contents(JPATH_ROOT . '/.github/workflows/ci.yml'));
        $this->assertStringContainsString('File already exists', $tester->getDisplay());
    }
}
