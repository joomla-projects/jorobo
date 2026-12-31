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

class InitCommandComposerScriptsTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(JPATH_ROOT);
    }

    /**
     * Runs init and declines all optional features, so no composer command is executed.
     * The tool configs a test needs are created beforehand.
     */
    private function runInit(): void
    {
        $tester = new CommandTester(new InitCommand());
        $tester->setInputs(['no', 'no', 'no', 'no', 'no']);
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
    }

    private function readComposerJson(): array
    {
        return json_decode(file_get_contents(JPATH_ROOT . '/composer.json'), true);
    }

    public function testScriptsAreAddedForAllConfiguredTools(): void
    {
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/foo", "require": {}}');

        foreach (['phpunit.xml.dist', '.php-cs-fixer.dist.php', 'ruleset.xml', 'phpstan.neon'] as $file) {
            touch(JPATH_ROOT . '/' . $file);
        }

        $this->runInit();

        $composer = $this->readComposerJson();

        $this->assertSame('acme/foo', $composer['name']);
        $this->assertSame('phpunit', $composer['scripts']['test']);
        $this->assertSame(['php-cs-fixer fix --dry-run --diff', 'phpcs --standard=ruleset.xml src'], $composer['scripts']['lint']);
        $this->assertSame('php-cs-fixer fix', $composer['scripts']['lint:fix']);
        $this->assertSame('phpstan analyse', $composer['scripts']['stan']);

        // An empty object must stay an object, otherwise composer rejects the file
        $this->assertStringContainsString('"require": {}', file_get_contents(JPATH_ROOT . '/composer.json'));
    }

    public function testScriptsAreOnlyAddedForConfiguredTools(): void
    {
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/foo"}');
        touch(JPATH_ROOT . '/phpunit.xml.dist');

        $this->runInit();

        $this->assertSame(['test' => 'phpunit'], $this->readComposerJson()['scripts']);
    }

    public function testExistingScriptsAreKept(): void
    {
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/foo", "scripts": {"test": "my-tests", "build": "robo build"}}');
        touch(JPATH_ROOT . '/phpunit.xml.dist');
        touch(JPATH_ROOT . '/phpstan.neon');

        $this->runInit();

        $this->assertSame(
            ['test' => 'my-tests', 'build' => 'robo build', 'stan' => 'phpstan analyse'],
            $this->readComposerJson()['scripts']
        );
    }

    public function testComposerJsonIsUntouchedWithoutTools(): void
    {
        $original = "{\n  \"name\": \"acme/foo\"\n}\n";
        file_put_contents(JPATH_ROOT . '/composer.json', $original);

        $this->runInit();

        $this->assertSame($original, file_get_contents(JPATH_ROOT . '/composer.json'));
    }
}
