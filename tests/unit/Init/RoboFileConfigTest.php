<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Init;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs the RoboFile that `jorobo init` ships (assets/init/RoboFile.php) in a fresh checkout,
 * which only has jorobo.dist.ini, and checks that every command creates jorobo.ini from it.
 */
class RoboFileConfigTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);

        $this->projectDir = sys_get_temp_dir() . '/jorobo-init-config-' . uniqid('', true);
        mkdir($this->projectDir . '/vendor', 0777, true);
        mkdir($this->projectDir . '/src');
        mkdir($this->projectDir . '/joomla');

        copy($root . '/assets/init/RoboFile.php', $this->projectDir . '/RoboFile.php');

        // The shipped RoboFile loads vendor/autoload.php of the project, point it to ours
        file_put_contents(
            $this->projectDir . '/vendor/autoload.php',
            '<?php return require ' . var_export($root . '/vendor/autoload.php', true) . ';'
        );

        file_put_contents($this->projectDir . '/jorobo.dist.ini', <<<INI
            extension = com_test
            version = 1.0.0
            source = src
            target = package
            [header]
            files = php
            exclude =
            text = "/* header */"
            INI);
    }

    protected function tearDown(): void
    {
        try {
            (new Filesystem())->remove($this->projectDir);
        } catch (\Exception $e) {
            // Windows sometimes still holds a handle on the build folder, ignore leftovers in the temp folder
        }
    }

    public static function commandProvider(): array
    {
        return [
            'build'     => [['build']],
            'headers'   => [['headers']],
            'bump'      => [['bump']],
            'map'       => [['map', 'joomla']],
            'assetJSON' => [['asset:json']],
            'changelog' => [['changelog']],
        ];
    }

    #[DataProvider('commandProvider')]
    public function testCommandCreatesJoroboIniFromTheDistFile(array $args): void
    {
        $process = new Process(
            array_merge([PHP_BINARY, dirname(__DIR__, 3) . '/vendor/consolidation/robo/robo', '--no-ansi'], $args),
            $this->projectDir
        );
        $process->run();

        $this->assertFileExists($this->projectDir . '/jorobo.ini', $process->getOutput() . $process->getErrorOutput());
        $this->assertStringNotContainsString('Config file jorobo.ini not available', $process->getOutput() . $process->getErrorOutput());
    }
}
