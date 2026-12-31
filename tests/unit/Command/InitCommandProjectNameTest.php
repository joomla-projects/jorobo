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

class InitCommandProjectNameTest extends TestCase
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
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/my-extension"}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(JPATH_ROOT);
    }

    /**
     * Runs init and declines all optional features, so no composer command is executed.
     */
    private function runInit(string $name): CommandTester
    {
        $tester = new CommandTester(new InitCommand());
        $tester->setInputs([$name, 'no', 'no', 'no', 'no', 'no']);
        $tester->execute([]);

        return $tester;
    }

    public function testPlaceholderIsReplacedWithTheGivenName(): void
    {
        $tester = $this->runInit('Weblinks');

        $this->assertSame(0, $tester->getStatusCode());

        $ini = file_get_contents(JPATH_ROOT . '/jorobo.dist.ini');

        $this->assertStringNotContainsString('##PROJECT##', $ini);
        $this->assertMatchesRegularExpression('/^extension = weblinks\r?$/m', $ini);
    }

    public function testDefaultNameIsDerivedFromComposerPackageName(): void
    {
        $this->runInit('');

        $ini = file_get_contents(JPATH_ROOT . '/jorobo.dist.ini');

        $this->assertMatchesRegularExpression('/^extension = myextension\r?$/m', $ini);
    }

    public function testInvalidNameIsAskedAgain(): void
    {
        $tester = new CommandTester(new InitCommand());
        $tester->setInputs(['my extension!', 'foo', 'no', 'no', 'no', 'no', 'no']);
        $tester->execute([]);

        $this->assertStringContainsString('may only contain', $tester->getDisplay());
        $this->assertMatchesRegularExpression('/^extension = foo\r?$/m', file_get_contents(JPATH_ROOT . '/jorobo.dist.ini'));
    }

    public function testExistingIniWithPlaceholderIsCompleted(): void
    {
        file_put_contents(JPATH_ROOT . '/jorobo.dist.ini', "extension = ##PROJECT##\nversion = 2.0.0\n");

        $this->runInit('foo');

        $this->assertSame("extension = foo\nversion = 2.0.0\n", file_get_contents(JPATH_ROOT . '/jorobo.dist.ini'));
    }
}
