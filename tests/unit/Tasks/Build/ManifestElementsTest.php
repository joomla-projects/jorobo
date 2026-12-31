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
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

/**
 * ##UPDATESERVERS##, ##CHANGELOGURL##, ##DLID## and ##BLOCK_CHILD_UNINSTALL## are filled from the [manifest] section
 */
class ManifestElementsTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private const PLACEHOLDERS = '##UPDATESERVERS## ##CHANGELOGURL## ##DLID## ##BLOCK_CHILD_UNINSTALL##';

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-manifest-' . uniqid('', true);

        $this->writeFile(
            'src/administrator/manifests/packages/pkg_foo.xml',
            '<extension type="package"><version>##VERSION##</version>' . self::PLACEHOLDERS . '</extension>'
        );
        $this->writeFile(
            'src/modules/mod_foo/mod_foo.xml',
            '<extension type="module"><files>##MODULE_FILES##</files>' . self::PLACEHOLDERS . '</extension>'
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testConfiguredElementsAreWritten()
    {
        $this->writeIni(<<<INI
            [manifest]
            updateserver = "https://example.org/updates.xml?a=1&b=2"
            updateserver_name = "Foo Updates"
            changelogurl = https://example.org/changelog.xml
            dlid_prefix = "dlid="
            dlid_suffix = "&foo=bar"
            block_child_uninstall = true
            INI);

        $result = $this->buildPackage(['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $xml = simplexml_load_file($this->tmpDir . '/dist/foo-1.0.0/administrator/manifests/packages/pkg_foo.xml');

        $this->assertNotFalse($xml);
        $this->assertCount(1, $xml->updateservers->server);
        $this->assertSame('https://example.org/updates.xml?a=1&b=2', (string) $xml->updateservers->server);
        $this->assertSame('extension', (string) $xml->updateservers->server['type']);
        $this->assertSame('Foo Updates', (string) $xml->updateservers->server['name']);
        $this->assertSame('https://example.org/changelog.xml', (string) $xml->changelogurl);
        $this->assertSame('dlid=', (string) $xml->dlid['prefix']);
        $this->assertSame('&foo=bar', (string) $xml->dlid['suffix']);
        $this->assertSame('true', (string) $xml->blockChildUninstall);
    }

    public function testUpdateServerNameDefaultsToTheExtensionName()
    {
        $this->writeIni("[manifest]\nupdateserver = https://example.org/updates.xml\n");

        $result = $this->buildModule('mod_foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $xml = simplexml_load_file($this->tmpDir . '/dist/foo-1.0.0/modules/mod_foo/mod_foo.xml');

        $this->assertNotFalse($xml);
        $this->assertSame('foo', (string) $xml->updateservers->server['name']);
        $this->assertCount(0, $xml->changelogurl);
        $this->assertCount(0, $xml->dlid);
        $this->assertCount(0, $xml->blockChildUninstall);
    }

    public function testPlaceholdersAreRemovedWithoutConfiguration()
    {
        $this->writeIni('');

        $result = $this->buildModule('mod_foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $manifest = file_get_contents($this->tmpDir . '/dist/foo-1.0.0/modules/mod_foo/mod_foo.xml');

        $this->assertStringNotContainsString('##', $manifest);
        $this->assertStringNotContainsString('updateservers', $manifest);
    }

    private function writeIni(string $manifestSection): void
    {
        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n" . $manifestSection);
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $path = $this->tmpDir . '/' . $relativePath;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $content);
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }
}
