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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

#[RequiresPhpExtension('ftp')]
class FtpUploadFolderTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = str_replace('\\', '/', sys_get_temp_dir()) . '/jorobo-ftp-folder-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist', 0777, true);
        file_put_contents($this->tmpDir . '/dist/testextension-1.2.3.zip', 'zip');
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

    private function writeIni(?string $folder): void
    {
        $lines = [
            'extension = testextension',
            'version = 1.2.3',
            'source = src',
            'target = zip ftp',
            '[ftp]',
            'host = ftp.example.com',
            'user = user',
            'password = secret',
            'target = /htdocs',
        ];

        if ($folder !== null) {
            $lines[] = 'folder = ' . $folder;
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", $lines));
    }

    private function createFiles(string ...$files): void
    {
        foreach ($files as $file) {
            if (!is_dir(\dirname($this->tmpDir . '/' . $file))) {
                mkdir(\dirname($this->tmpDir . '/' . $file), 0777, true);
            }

            file_put_contents($this->tmpDir . '/' . $file, 'content');
        }
    }

    /**
     * An FtpUpload task that records the FTP calls instead of connecting to a server
     */
    private function newFtpUpload(array $failingPuts = []): FtpUpload
    {
        return new class (['base' => $this->tmpDir], $failingPuts) extends FtpUpload {
            public array $calls = [];

            public function __construct($params, private array $failingPuts)
            {
                parent::__construct($params);
            }

            protected function ftp($function, ...$args)
            {
                // Drop the connection argument
                if ($function !== 'connect' && $function !== 'ssl_connect') {
                    array_shift($args);
                }

                // Drop the transfer mode
                if ($function === 'put') {
                    array_pop($args);

                    if (\in_array($args[0], $this->failingPuts, true)) {
                        return false;
                    }
                }

                $this->calls[] = [$function, ...$args];

                return true;
            }
        };
    }

    private function uploads(array $calls, string $base): array
    {
        $result = [];

        foreach ($calls as $call) {
            if ($call[0] === 'mkdir') {
                $result[] = ['mkdir', $call[1]];
            } elseif ($call[0] === 'put') {
                $result[] = ['put', $call[1], substr($call[2], \strlen($base) + 1)];
            }
        }

        return $result;
    }

    // ── tests ────────────────────────────────────────────────────────────────

    public function testWithoutFolderTheArchiveIsUploaded(): void
    {
        $this->writeIni(null);
        $ftp = $this->newFtpUpload();

        $this->assertTrue($ftp->run()->wasSuccessful());
        $this->assertSame(
            [['put', 'testextension-1.2.3.zip', 'dist/testextension-1.2.3.zip']],
            $this->uploads($ftp->calls, $this->tmpDir)
        );
    }

    public function testFolderTreeIsUploaded(): void
    {
        $this->writeIni('build/site');
        $this->createFiles(
            'build/site/index.html',
            'build/site/media/css/style.css',
            'build/site/media/js/app.js'
        );
        mkdir($this->tmpDir . '/build/site/empty');
        $ftp = $this->newFtpUpload();

        $this->assertTrue($ftp->run()->wasSuccessful());

        $uploads = $this->uploads($ftp->calls, $this->tmpDir . '/build/site');

        // The order of the directory listing differs between file systems
        usort($uploads, fn ($a, $b) => strcmp($a[1], $b[1]));

        $this->assertSame(
            [
                ['mkdir', 'empty'],
                ['put', 'index.html', 'index.html'],
                ['mkdir', 'media'],
                ['mkdir', 'media/css'],
                ['put', 'media/css/style.css', 'media/css/style.css'],
                ['mkdir', 'media/js'],
                ['put', 'media/js/app.js', 'media/js/app.js'],
            ],
            $uploads
        );

        // Folders have to be created before the files in them are uploaded
        $order = array_map(fn ($call) => $call[1], array_values(array_filter($ftp->calls, fn ($call) => \in_array($call[0], ['mkdir', 'put'], true))));
        $this->assertLessThan(array_search('media/css/style.css', $order, true), array_search('media/css', $order, true));
        $this->assertLessThan(array_search('media/css', $order, true), array_search('media', $order, true));

        // The upload goes into the configured target directory
        $this->assertContains(['chdir', '/htdocs'], $ftp->calls);
    }

    public function testFailedFileUploadIsAnError(): void
    {
        $this->writeIni('build/site');
        $this->createFiles('build/site/index.html', 'build/site/media/app.js');
        $ftp = $this->newFtpUpload(['media/app.js']);

        $result = $ftp->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('media/app.js', $result->getMessage());
    }

    public function testMissingFolderFailsBeforeConnecting(): void
    {
        $this->writeIni('build/missing');
        $ftp = $this->newFtpUpload();

        $result = $ftp->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('build/missing', $result->getMessage());
        $this->assertSame([], $ftp->calls);
    }
}
