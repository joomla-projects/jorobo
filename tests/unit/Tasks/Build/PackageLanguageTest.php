<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Build;

use Joomla\Jorobo\Tasks\Build\Tasks;
use Joomla\Jorobo\Tasks\Deploy\Package as DeployPackage;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Site and administrator language files of a package are listed in its manifest and added to the package zip.
 */
class PackageLanguageTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base = sys_get_temp_dir() . '/jorobo-package-language-' . uniqid('', true);

        $this->write('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
        $this->write(
            'src/administrator/manifests/packages/pkg_foo.xml',
            '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<extension type="package"><name>pkg_foo</name><languages folder="language">##LANGUAGE_FILES##</languages></extension>'
        );
        $this->write('src/language/en-GB/pkg_foo.sys.ini', 'SITE="Site"');
        $this->write('src/administrator/language/en-GB/pkg_foo.sys.ini', 'ADMIN="Admin"');
        $this->write('src/administrator/language/de-DE/pkg_foo.sys.ini', 'ADMIN="Admin"');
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

    private function write(string $path, string $content): void
    {
        $path = $this->base . '/' . $path;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $content);
    }

    private function buildManifest(): \SimpleXMLElement
    {
        $result = $this->buildPackage(['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        return simplexml_load_file($this->base . '/dist/foo-1.0.0/administrator/manifests/packages/pkg_foo.xml');
    }

    public function testManifestListsSiteAndAdministratorLanguageFiles(): void
    {
        $manifest  = $this->buildManifest();
        $languages = [];

        foreach ($manifest->languages->language as $language) {
            $languages[(string) $language] = [(string) $language['tag'], (string) $language['client']];
        }

        ksort($languages);

        $this->assertSame(
            [
                'administrator/de-DE/pkg_foo.sys.ini' => ['de-DE', 'administrator'],
                'administrator/en-GB/pkg_foo.sys.ini' => ['en-GB', 'administrator'],
                'en-GB/pkg_foo.sys.ini'               => ['en-GB', ''],
            ],
            $languages
        );
    }

    public function testPackageZipContainsEveryListedLanguageFile(): void
    {
        $manifest = $this->buildManifest();

        // The deploy task zips dist/current, which is a link to the build folder
        $fs = new Filesystem();
        $fs->mirror($this->base . '/dist/foo-1.0.0', $this->base . '/dist/current');
        $fs->mkdir($this->base . '/dist/zips');

        (new DeployPackage(['base' => $this->base]))->createPackageZip();

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->base . '/dist/pkg-foo-1.0.0.zip'));

        $folder = (string) $manifest->languages['folder'];

        foreach ($manifest->languages->language as $language) {
            $this->assertNotFalse(
                $zip->locateName($folder . '/' . $language),
                'Missing in the package zip: ' . $folder . '/' . $language
            );
        }

        $this->assertSame('ADMIN="Admin"', $zip->getFromName('language/administrator/en-GB/pkg_foo.sys.ini'));
        $this->assertSame('SITE="Site"', $zip->getFromName('language/en-GB/pkg_foo.sys.ini'));

        $zip->close();
    }
}
