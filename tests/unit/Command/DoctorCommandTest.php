<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use Joomla\Jorobo\Command\DoctorCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class DoctorCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/jorobo-doctor-test-' . uniqid('', true);
        mkdir($this->root . '/src', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function writeIni(string $content, string $file = 'jorobo.ini'): void
    {
        file_put_contents($this->root . '/' . $file, $content);
    }

    private function runDoctor(bool $canSymlink = true): CommandTester
    {
        $command = new class ($this->root, $canSymlink) extends DoctorCommand {
            public function __construct(string $root, private bool $symlinks)
            {
                parent::__construct($root);
            }

            protected function canSymlink(): bool
            {
                return $this->symlinks;
            }
        };

        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }

    public function testValidProjectPasses(): void
    {
        $this->writeIni("extension = weblinks\nversion = 1.0.0\nsource = src\ntarget = package\n");

        $tester = $this->runDoctor();

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('[OK]    ext-dom', $tester->getDisplay());
        $this->assertStringContainsString('Everything looks fine', $tester->getDisplay());
    }

    public function testMissingConfigurationFails(): void
    {
        $tester = $this->runDoctor();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('Neither jorobo.ini nor jorobo.dist.ini found', $tester->getDisplay());
    }

    public function testUnreplacedProjectPlaceholderInDistIniFails(): void
    {
        $this->writeIni("extension = ##PROJECT##\nversion = 1.0.0\nsource = src\n", 'jorobo.dist.ini');

        $tester  = $this->runDoctor();
        $display = $tester->getDisplay();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('jorobo.ini not found, checking jorobo.dist.ini', $display);
        $this->assertStringContainsString('extension still contains ##PROJECT##', $display);
    }

    public function testPlaceholdersInOptionalSectionsAreWarnings(): void
    {
        $this->writeIni(<<<'INI'
            extension = weblinks
            version = 1.0.0
            source = src

            [header]
            text = "
            /**
             * @package     ###PACKAGE###
             * @copyright   (C) ##YEAR## ##COMPANY##
             */
            "
            INI);

        $tester  = $this->runDoctor();
        $display = $tester->getDisplay();

        $this->assertSame(0, $tester->getStatusCode(), $display);
        $this->assertStringContainsString('[header] text still contains ###PACKAGE###, ##COMPANY##', $display);
        // ##YEAR## is replaced by the headers task itself
        $this->assertStringNotContainsString('##YEAR##', $display);
        $this->assertStringContainsString('1 warning(s)', $display);
    }

    public function testMissingKeysAndSourceFolderFail(): void
    {
        $this->writeIni("extension = weblinks\nsource = source\n");

        $tester  = $this->runDoctor();
        $display = $tester->getDisplay();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('"version" is not set', $display);
        $this->assertStringContainsString('The source folder "source" does not exist', $display);
    }

    public function testMissingSymlinkRightsAreAWarning(): void
    {
        $this->writeIni("extension = weblinks\nversion = 1.0.0\nsource = src\n");

        $tester = $this->runDoctor(false);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Symlinks can\'t be created', $tester->getDisplay());
    }

    public function testSymlinkProbeCleansUp(): void
    {
        $method = new \ReflectionMethod(DoctorCommand::class, 'canSymlink');
        $before = glob(sys_get_temp_dir() . '/jorobo-doctor-*') ?: [];

        $method->invoke(new DoctorCommand($this->root));

        $this->assertSame($before, glob(sys_get_temp_dir() . '/jorobo-doctor-*') ?: []);
    }
}
