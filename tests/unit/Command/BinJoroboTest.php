<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Checks how bin/jorobo finds the autoloader and the project root.
 */
class BinJoroboTest extends TestCase
{
    private string $root;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->root   = dirname(__DIR__, 3);
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-bin-' . uniqid('', true);
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
    }

    private function runJorobo(array $command, string $cwd): Process
    {
        $process = new Process(array_merge([PHP_BINARY], $command, ['--no-interaction', '--no-ansi']), $cwd, ['COLUMNS' => '1000']);
        $process->run();

        return $process;
    }

    public function testRunsFromACheckoutOfJorobo(): void
    {
        $process = $this->runJorobo([$this->root . '/bin/jorobo', 'list'], $this->root);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString('init', $process->getOutput());
    }

    public function testUsesTheAutoloaderFromTheComposerProxy(): void
    {
        // A project with a custom vendor-dir: Composer's bin proxy sets $_composer_autoload_path
        mkdir($this->tmpDir . '/lib/vendor/bin', 0777, true);
        file_put_contents(
            $this->tmpDir . '/lib/vendor/autoload.php',
            '<?php return require ' . var_export($this->root . '/vendor/autoload.php', true) . ';'
        );
        file_put_contents(
            $this->tmpDir . '/lib/vendor/bin/jorobo',
            "<?php\n\$GLOBALS['_composer_autoload_path'] = __DIR__ . '/../autoload.php';\n"
            . 'include ' . var_export($this->root . '/bin/jorobo', true) . ";\n"
        );

        $process = $this->runJorobo([$this->tmpDir . '/lib/vendor/bin/jorobo', 'list'], $this->tmpDir);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString('init', $process->getOutput());
    }

    public function testUsesTheCurrentDirectoryOutsideTheRootPackage(): void
    {
        // Like a global installation: the current directory isn't inside the root package (here: JoRobo itself).
        // Without a composer.json, init stops and reports the project root it found.
        $process = $this->runJorobo([$this->root . '/bin/jorobo', 'init'], $this->tmpDir);

        $this->assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString(
            'The discovered path was ' . realpath($this->tmpDir),
            preg_replace('/\s+/', ' ', str_replace(' ! ', ' ', $process->getOutput()))
        );
    }
}
