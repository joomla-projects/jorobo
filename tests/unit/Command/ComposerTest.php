<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Checks that the init and rector commands run Composer in the project root and report Composer failures.
 *
 * The commands run in a subprocess (they rely on the JPATH_ROOT constant) with a fake `composer`
 * first in the PATH, which records its working directory and exits with a configurable code.
 */
class ComposerTest extends TestCase
{
    private string $tmpDir;

    private string $projectDir;

    private string $binDir;

    protected function setUp(): void
    {
        $this->tmpDir     = sys_get_temp_dir() . '/jorobo-composer-' . uniqid('', true);
        // A path with characters a shell would interpret
        $this->projectDir = $this->tmpDir . '/R&D project';
        $this->binDir     = $this->tmpDir . '/bin';

        mkdir($this->projectDir, 0777, true);
        mkdir($this->binDir, 0777, true);
        file_put_contents($this->projectDir . '/composer.json', '{}');

        if (\DIRECTORY_SEPARATOR === '\\') {
            file_put_contents(
                $this->binDir . '/composer.bat',
                "@echo off\r\necho \"%CD%\">> \"%~dp0cwd.txt\"\r\nexit /b %FAKE_COMPOSER_EXIT%\r\n"
            );
        } else {
            file_put_contents(
                $this->binDir . '/composer',
                "#!/bin/sh\npwd >> \"\$(dirname \"\$0\")/cwd.txt\"\nexit \$FAKE_COMPOSER_EXIT\n"
            );
            chmod($this->binDir . '/composer', 0755);
        }

        $root = dirname(__DIR__, 3);
        file_put_contents($this->tmpDir . '/run.php', '<?php
require ' . var_export($root . '/vendor/autoload.php', true) . ';
define("JPATH_ROOT", ' . var_export($this->projectDir, true) . ');
define("JOROBO_ROOT", ' . var_export($root, true) . ');
$application = new Symfony\Component\Console\Application();
$application->add(new Joomla\Jorobo\Command\InitCommand());
$application->add(new Joomla\Jorobo\Command\RectorCommand());
$application->run();
');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
    }

    private function runCommand(string $command, int $composerExitCode): Process
    {
        // Prepend the fake composer to the PATH, using the variable name the OS uses (e.g. "Path" on Windows)
        $pathName = 'PATH';

        foreach (array_keys(getenv()) as $name) {
            if (strcasecmp($name, 'PATH') === 0) {
                $pathName = $name;
            }
        }

        $process = new Process(
            [PHP_BINARY, $this->tmpDir . '/run.php', $command, '--no-interaction'],
            // Run from somewhere else than the project root
            dirname(__DIR__, 3),
            [
                $pathName            => $this->binDir . PATH_SEPARATOR . getenv($pathName),
                'FAKE_COMPOSER_EXIT' => (string) $composerExitCode,
            ]
        );
        $process->run();

        return $process;
    }

    /**
     * @return string[]
     */
    private function composerWorkingDirs(): array
    {
        $file = $this->binDir . '/cwd.txt';

        if (!is_file($file)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($line) => trim($line, " \r\n\""), file($file))));
    }

    public static function commandProvider(): array
    {
        return [
            'init'   => ['init', 3],
            'rector' => ['rector', 1],
        ];
    }

    #[DataProvider('commandProvider')]
    public function testComposerRunsInTheProjectRoot(string $command, int $composerCalls): void
    {
        $process = $this->runCommand($command, 0);

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        $dirs = $this->composerWorkingDirs();
        $this->assertCount($composerCalls, $dirs, 'Composer was not called as expected');

        foreach ($dirs as $dir) {
            $this->assertSame(realpath($this->projectDir), realpath($dir));
        }
    }

    #[DataProvider('commandProvider')]
    public function testComposerFailureIsReported(string $command): void
    {
        $process = $this->runCommand($command, 2);

        $this->assertNotSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $this->assertStringContainsString('Composer failed with exit code 2', $process->getOutput());
    }
}
