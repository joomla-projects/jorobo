<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Build;

use Joomla\Jorobo\Tasks\Build\Tasks;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class StandaloneLibraryTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base = sys_get_temp_dir() . '/jorobo-library-' . uniqid('', true);

        mkdir($this->base . '/src/libraries/foo/src', 0777, true);
        file_put_contents($this->base . '/jorobo.ini', "extension = foo\nversion = 1.2.3\nsource = src\ntarget = package\n");
        file_put_contents($this->base . '/src/libraries/foo/src/Foo.php', '<?php');
        file_put_contents(
            $this->base . '/src/libraries/foo/foo.xml',
            '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<extension type="library" method="upgrade"><name>lib_foo</name><libraryname>foo</libraryname>'
            . '<version>##VERSION##</version><files>##LIBRARYFILES##</files><media>##MEDIA_FILES##</media></extension>'
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->base);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    public static function hasComponentProvider(): array
    {
        return [
            'standalone library'     => [false],
            'library with component' => [true],
        ];
    }

    #[DataProvider('hasComponentProvider')]
    public function testManifestIsInTheLibraryFolderAndFilledIn(bool $hasComponent): void
    {
        $result = $this->buildLibrary('foo', ['base' => $this->base], $hasComponent)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $libraryFolder = $this->base . '/dist/foo-1.2.3/libraries/foo';

        // The library folder is zipped as it is, so the manifest has to be in its root
        $this->assertFileExists($libraryFolder . '/foo.xml');
        $this->assertFileExists($libraryFolder . '/src/Foo.php');
        $this->assertDirectoryDoesNotExist($libraryFolder . '/libraries');

        $manifest = file_get_contents($libraryFolder . '/foo.xml');

        $this->assertStringNotContainsString('##', $manifest);
        $this->assertStringContainsString('<version>1.2.3</version>', $manifest);
        $this->assertStringContainsString('<folder>src</folder>', $manifest);
    }
}
