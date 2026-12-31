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
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class InitCommandGitattributesTest extends TestCase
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
        $this->removeProject();
        mkdir(JPATH_ROOT, 0777, true);
        file_put_contents(JPATH_ROOT . '/composer.json', '{"name": "acme/foo"}');
    }

    protected function tearDown(): void
    {
        $this->removeProject();
    }

    private function removeProject(): void
    {
        $fs = new Filesystem();

        if (is_dir(JPATH_ROOT)) {
            // git creates read-only object files, which can't be deleted on Windows
            $fs->chmod(JPATH_ROOT, 0777, 0000, true);
        }

        $fs->remove(JPATH_ROOT);
    }

    /**
     * Runs init with only the git files selected, so no composer command is executed.
     */
    private function runInit(): void
    {
        $tester = new CommandTester(new InitCommand());
        // all options: no, codestyle: no, git files: yes, phpstan: no, tests: no
        $tester->setInputs(['no', 'no', 'yes', 'no', 'no']);
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testGitattributesIsCreated(): void
    {
        $this->runInit();

        $this->assertFileExists(JPATH_ROOT . '/.gitattributes');

        $content = file_get_contents(JPATH_ROOT . '/.gitattributes');

        $this->assertMatchesRegularExpression('/^\* text=auto eol=lf\r?$/m', $content);

        foreach (['/tests', '/dist', '/build', '/RoboFile.php', '/jorobo.dist.ini', '/.github'] as $path) {
            $this->assertMatchesRegularExpression(
                '#^' . preg_quote($path, '#') . ' export-ignore\r?$#m',
                $content,
                $path . ' is not export-ignored'
            );
        }
    }

    public function testExistingGitattributesIsKept(): void
    {
        file_put_contents(JPATH_ROOT . '/.gitattributes', "custom\n");

        $this->runInit();

        $this->assertSame("custom\n", file_get_contents(JPATH_ROOT . '/.gitattributes'));
    }

    public function testGitArchiveOnlyContainsTheExtensionSources(): void
    {
        $git = (new ExecutableFinder())->find('git');

        if ($git === null) {
            $this->markTestSkipped('git is not available');
        }

        $this->runInit();

        mkdir(JPATH_ROOT . '/tests/unit', 0777, true);
        file_put_contents(JPATH_ROOT . '/tests/unit/FooTest.php', "<?php\n");
        file_put_contents(JPATH_ROOT . '/src/foo.php', "<?php\n");

        $gitCommand = [$git, '-c', 'user.name=JoRobo', '-c', 'user.email=jorobo@example.com', '-c', 'core.autocrlf=false'];

        (new Process([$git, 'init', '-q'], JPATH_ROOT))->mustRun();
        (new Process([...$gitCommand, 'add', '-A'], JPATH_ROOT))->mustRun();
        (new Process([...$gitCommand, 'commit', '-q', '-m', 'Initial'], JPATH_ROOT))->mustRun();
        (new Process([$git, 'archive', '-o', 'archive.zip', 'HEAD'], JPATH_ROOT))->mustRun();

        $zip = new \ZipArchive();
        $zip->open(JPATH_ROOT . '/archive.zip');
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[] = $zip->getNameIndex($i);
        }

        $zip->close();

        $this->assertContains('src/foo.php', $files);
        $this->assertContains('composer.json', $files);
        $this->assertNotContains('tests/unit/FooTest.php', $files);
        $this->assertNotContains('RoboFile.php', $files);
        $this->assertNotContains('jorobo.dist.ini', $files);
        $this->assertNotContains('.gitattributes', $files);

        $eol = new Process([$git, 'check-attr', 'eol', '--', 'src/foo.php'], JPATH_ROOT);
        $eol->mustRun();

        $this->assertStringContainsString('src/foo.php: eol: lf', $eol->getOutput());
    }
}
