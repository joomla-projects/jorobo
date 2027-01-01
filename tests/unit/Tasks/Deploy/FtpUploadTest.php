<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/*
 * FtpUpload calls the ftp_* functions unqualified from its own namespace. PHP looks such calls up in the current
 * namespace before falling back to the global function, so the functions below replace the real FTP functions for
 * the task without touching the production code. They forward every call to FtpRecorder.
 */

namespace Joomla\Jorobo\Tasks\Deploy {

    use Joomla\Jorobo\Tests\Tasks\Deploy\FtpRecorder;

    // Allows running the tests without the ftp extension
    if (!\defined('FTP_BINARY')) {
        \define(__NAMESPACE__ . '\FTP_BINARY', 2);
    }

    function ftp_connect(...$args)
    {
        return FtpRecorder::call('ftp_connect', $args);
    }

    function ftp_ssl_connect(...$args)
    {
        return FtpRecorder::call('ftp_ssl_connect', $args);
    }

    function ftp_login(...$args)
    {
        return FtpRecorder::call('ftp_login', $args);
    }

    function ftp_pasv(...$args)
    {
        return FtpRecorder::call('ftp_pasv', $args);
    }

    function ftp_chdir(...$args)
    {
        return FtpRecorder::call('ftp_chdir', $args);
    }

    function ftp_put(...$args)
    {
        return FtpRecorder::call('ftp_put', $args);
    }

    function ftp_close(...$args)
    {
        return FtpRecorder::call('ftp_close', $args);
    }
}

namespace Joomla\Jorobo\Tests\Tasks\Deploy {

    use Joomla\Jorobo\Tasks\Deploy\FtpUpload;
    use Joomla\Jorobo\Tasks\JTask;
    use PHPUnit\Framework\TestCase;
    use Robo\Traits\TestTasksTrait;
    use Symfony\Component\Filesystem\Filesystem;

    /**
     * Records the calls of the fake ftp_* functions and returns prepared results
     */
    class FtpRecorder
    {
        public const CONNECTION = 'fake-ftp-connection';

        /** @var array[] */
        public static array $calls = [];

        /** @var array<string, mixed> */
        public static array $returns = [];

        public static function reset(): void
        {
            self::$calls   = [];
            self::$returns = [
                'ftp_connect'     => self::CONNECTION,
                'ftp_ssl_connect' => self::CONNECTION,
            ];
        }

        public static function call(string $function, array $args)
        {
            self::$calls[] = [$function, $args];

            return array_key_exists($function, self::$returns) ? self::$returns[$function] : true;
        }

        /**
         * Returns the arguments of every call of the given function
         *
         * @return  array[]
         */
        public static function callsOf(string $function): array
        {
            $calls = [];

            foreach (self::$calls as [$name, $args]) {
                if ($name === $function) {
                    $calls[] = $args;
                }
            }

            return $calls;
        }
    }

    class FtpUploadTest extends TestCase
    {
        use TestTasksTrait;

        private string $tmpDir;

        protected function setUp(): void
        {
            $this->initTestTasksTrait();
            $this->resetJConfig();
            FtpRecorder::reset();

            $this->tmpDir = sys_get_temp_dir() . '/jorobo-ftp-' . uniqid('', true);
            mkdir($this->tmpDir . '/src', 0777, true);
        }

        protected function tearDown(): void
        {
            (new Filesystem())->remove($this->tmpDir);
            $this->resetJConfig();
        }

        private function resetJConfig(): void
        {
            $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
            $prop->setAccessible(true);
            $prop->setValue(null, null);
        }

        private function newTask(string $target = 'zip', string $port = '21', string $ssl = 'false'): FtpUpload
        {
            file_put_contents($this->tmpDir . '/jorobo.ini', <<<INI
                extension = foo
                version = 1.2.0
                source = src
                target = {$target}

                [ftp]
                host = ftp.example.org
                port = {$port}
                user = deployer
                password = secret
                ssl = {$ssl}
                target = /uploads
                INI);

            return new FtpUpload(['base' => $this->tmpDir]);
        }

        public function testZipIsUploaded(): void
        {
            $result = $this->newTask('zip ftp')->run();

            $this->assertTrue($result->wasSuccessful(), $result->getMessage());
            $this->assertSame([['ftp.example.org', 21]], FtpRecorder::callsOf('ftp_connect'));
            $this->assertSame([[FtpRecorder::CONNECTION, 'deployer', 'secret']], FtpRecorder::callsOf('ftp_login'));
            $this->assertSame([[FtpRecorder::CONNECTION, true]], FtpRecorder::callsOf('ftp_pasv'));
            $this->assertSame([[FtpRecorder::CONNECTION, '/uploads']], FtpRecorder::callsOf('ftp_chdir'));

            $puts = FtpRecorder::callsOf('ftp_put');
            $this->assertCount(1, $puts);
            $this->assertSame(
                [FtpRecorder::CONNECTION, 'foo-1.2.0.zip', $this->tmpDir . '/dist/foo-1.2.0.zip'],
                array_slice($puts[0], 0, 3)
            );
        }

        public function testPackageIsUploadedWhenThePackageTargetIsSet(): void
        {
            $result = $this->newTask('package ftp')->run();

            $this->assertTrue($result->wasSuccessful(), $result->getMessage());

            $puts = FtpRecorder::callsOf('ftp_put');
            $this->assertCount(1, $puts);
            $this->assertSame('pkg-foo-1.2.0.zip', $puts[0][1]);
            $this->assertSame($this->tmpDir . '/dist/pkg-foo-1.2.0.zip', $puts[0][2]);
        }

        public function testTheConfiguredPortIsUsed(): void
        {
            $this->newTask('zip', '2121')->run();

            $this->assertSame([['ftp.example.org', 2121]], FtpRecorder::callsOf('ftp_connect'));
        }

        public function testPort21IsUsedWhenNoPortIsConfigured(): void
        {
            $this->newTask('zip', '')->run();

            $this->assertSame([['ftp.example.org', 21]], FtpRecorder::callsOf('ftp_connect'));
        }

        public function testSslConnectionIsUsedWhenEnabled(): void
        {
            $result = $this->newTask('zip', '21', 'true')->run();

            $this->assertTrue($result->wasSuccessful(), $result->getMessage());
            $this->assertSame([['ftp.example.org', 21]], FtpRecorder::callsOf('ftp_ssl_connect'));
            $this->assertSame([], FtpRecorder::callsOf('ftp_connect'));
        }

        public function testFailedConnectionIsAnError(): void
        {
            FtpRecorder::$returns['ftp_connect'] = false;

            $result = $this->newTask()->run();

            $this->assertFalse($result->wasSuccessful());
            $this->assertSame([], FtpRecorder::callsOf('ftp_login'));
            $this->assertSame([], FtpRecorder::callsOf('ftp_put'));
        }

        public function testFailedLoginIsAnError(): void
        {
            FtpRecorder::$returns['ftp_login'] = false;

            $result = $this->newTask()->run();

            $this->assertFalse($result->wasSuccessful());
            $this->assertSame([], FtpRecorder::callsOf('ftp_put'));
        }

        public function testMissingTargetFolderIsAnError(): void
        {
            FtpRecorder::$returns['ftp_chdir'] = false;

            $result = $this->newTask()->run();

            $this->assertFalse($result->wasSuccessful());
            $this->assertSame([], FtpRecorder::callsOf('ftp_put'));
        }

        public function testFailedUploadIsAnError(): void
        {
            FtpRecorder::$returns['ftp_put'] = false;

            $result = $this->newTask()->run();

            $this->assertFalse($result->wasSuccessful());
        }
    }
}
