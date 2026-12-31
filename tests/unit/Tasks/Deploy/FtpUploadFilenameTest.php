<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\FtpUpload;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

#[RequiresPhpExtension('ftp')]
class FtpUploadFilenameTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-ftp-filename-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    /**
     * Run the FTP upload with a subclass that records the FTP calls instead of connecting to a server
     *
     * @return  array  The arguments of the ftp_put() call: remote file, local file
     */
    private function runUpload(string $target, ?string $filename): array
    {
        $lines = [
            'extension = TestExtension',
            'version = 1.2.3',
            'source = src',
            'target = ' . $target,
            '[ftp]',
            'host = ftp.example.com',
            'user = user',
            'password = secret',
            'target = /downloads',
        ];

        if ($filename !== null) {
            $lines[] = 'filename = ' . $filename;
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", $lines));

        $ftp = new class (['base' => $this->tmpDir]) extends FtpUpload {
            public array $put = [];

            protected function ftp($function, ...$args)
            {
                if ($function === 'put') {
                    $this->put = [$args[1], $args[2]];
                }

                return true;
            }
        };

        $this->assertTrue($ftp->run()->wasSuccessful());

        return $ftp->put;
    }

    // ── tests ────────────────────────────────────────────────────────────────

    #[DataProvider('provideFilenames')]
    public function testRemoteFilename(string $target, ?string $filename, string $expectedRemote, string $expectedLocal): void
    {
        [$remote, $local] = $this->runUpload($target, $filename);

        $this->assertSame($expectedRemote, $remote);
        $this->assertSame($this->tmpDir . '/dist/' . $expectedLocal, $local);
    }

    public static function provideFilenames(): array
    {
        return [
            'zip keeps its name by default' => [
                'zip ftp', null, 'testextension-1.2.3.zip', 'testextension-1.2.3.zip',
            ],
            'package keeps its name by default' => [
                'package ftp', null, 'pkg-testextension-1.2.3.zip', 'pkg-testextension-1.2.3.zip',
            ],
            'empty setting keeps the name' => [
                'zip ftp', '', 'testextension-1.2.3.zip', 'testextension-1.2.3.zip',
            ],
            'fixed name' => [
                'zip ftp', 'latest.zip', 'latest.zip', 'testextension-1.2.3.zip',
            ],
            'placeholders' => [
                'package ftp', '##EXTENSION##_##VERSION##.zip', 'TestExtension_1.2.3.zip', 'pkg-testextension-1.2.3.zip',
            ],
            'path relative to the target' => [
                'zip ftp', 'archive/##VERSION##/ext.zip', 'archive/1.2.3/ext.zip', 'testextension-1.2.3.zip',
            ],
        ];
    }
}
