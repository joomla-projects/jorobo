<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use Joomla\Jorobo\Command\InitCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class InitCommandNonInteractiveTest extends TestCase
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

    // The features that run composer are always skipped, so no composer command is executed.

    public function testNoInteractionSetsUpAllFeaturesExceptSkippedOnes(): void
    {
        $tester = new CommandTester(new InitCommand());
        $tester->execute(['--skip' => ['codestyle,phpstan', 'tests']], ['interactive' => false]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Setting up: gitignore', $tester->getDisplay());
        $this->assertFileExists(JPATH_ROOT . '/RoboFile.php');
        $this->assertFileExists(JPATH_ROOT . '/jorobo.dist.ini');
        $this->assertFileExists(JPATH_ROOT . '/.gitignore');
        $this->assertFileDoesNotExist(JPATH_ROOT . '/.php-cs-fixer.dist.php');
        $this->assertFileDoesNotExist(JPATH_ROOT . '/phpstan.neon');
        $this->assertFileDoesNotExist(JPATH_ROOT . '/phpunit.xml.dist');
    }

    public function testSkippedFeaturesAreNotAskedFor(): void
    {
        $tester = new CommandTester(new InitCommand());
        // Only the gitignore question may be asked; any other question would fail with missing input.
        $tester->setInputs(['no']);
        $tester->execute(['--skip' => ['codestyle', 'phpstan', 'tests']]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringNotContainsString('all options', $tester->getDisplay());
        $this->assertStringContainsString('gitignore', $tester->getDisplay());
        $this->assertFileDoesNotExist(JPATH_ROOT . '/.gitignore');
        $this->assertFileExists(JPATH_ROOT . '/RoboFile.php');
    }

    public function testUnknownFeatureFails(): void
    {
        $tester = new CommandTester(new InitCommand());
        $tester->execute(['--skip' => ['phpstan', 'docker']], ['interactive' => false]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('docker', $tester->getDisplay());
        $this->assertFileDoesNotExist(JPATH_ROOT . '/RoboFile.php');
    }
}
