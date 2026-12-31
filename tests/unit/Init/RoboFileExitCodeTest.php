<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Init;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs the RoboFile that `jorobo init` ships (assets/init/RoboFile.php) in a fresh project
 * and checks that failing commands exit with a non-zero code.
 */
class RoboFileExitCodeTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);

        $this->projectDir = sys_get_temp_dir() . '/jorobo-init-robofile-' . uniqid('', true);
        mkdir($this->projectDir . '/vendor', 0777, true);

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
            INI);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    private function runRobo(string ...$args): Process
    {
        $process = new Process(
            array_merge([PHP_BINARY, dirname(__DIR__, 3) . '/vendor/consolidation/robo/robo', '--no-ansi'], $args),
            $this->projectDir
        );
        $process->run();

        return $process;
    }

    public function testBuildExitsNonZeroWhenTheBuildFails(): void
    {
        // The source folder doesn't exist, so the build fails
        $process = $this->runRobo('build');

        $this->assertNotSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    public function testHeadersExitsNonZeroWhenTheTaskFails(): void
    {
        $process = $this->runRobo('headers');

        $this->assertNotSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    public function testHeadersExitsZeroOnSuccess(): void
    {
        mkdir($this->projectDir . '/src');
        file_put_contents($this->projectDir . '/jorobo.dist.ini', "\n[header]\nfiles = php\nexclude =\ntext = \"/* header */\"\n", FILE_APPEND);

        $process = $this->runRobo('headers');

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }
}
