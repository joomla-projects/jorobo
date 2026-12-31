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
 * ##UPDATE_SCHEMAS## declares the sql/updates/<type> folders of an extension
 */
class UpdateSchemasTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private const MANIFEST_UPDATE = <<<XML
            <update>
                <schemas>
                    ##UPDATE_SCHEMAS##
                </schemas>
            </update>
        XML;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-schemas-' . uniqid('', true);

        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = zip\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testComponentDeclaresItsUpdateFolders()
    {
        $admin = 'src/administrator/components/com_foo';

        $this->writeFile($admin . '/foo.xml', $this->manifest('component', '<administration><files folder="administrator/components/com_foo">##BACKEND_COMPONENT_FILES##</files></administration>'));
        $this->writeFile($admin . '/sql/updates/mysql/1.0.0.sql', '');
        $this->writeFile($admin . '/sql/updates/postgresql/1.0.0.sql', '');

        $result = $this->buildComponent('foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $build = $this->tmpDir . '/dist/foo-1.0.0';

        $this->assertFileExists($build . '/administrator/components/com_foo/sql/updates/mysql/1.0.0.sql');
        $this->assertSame(
            ['mysql' => 'sql/updates/mysql', 'postgresql' => 'sql/updates/postgresql'],
            $this->schemaPaths($build . '/foo.xml')
        );
    }

    public function testPluginDeclaresItsUpdateFolders()
    {
        $plugin = 'src/plugins/system/foo';

        $this->writeFile($plugin . '/foo.xml', $this->manifest('plugin', '<files>##FILES##</files>'));
        $this->writeFile($plugin . '/sql/updates/mysql/1.0.0.sql', '');

        $result = $this->buildPlugin('system', 'foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertSame(
            ['mysql' => 'sql/updates/mysql'],
            $this->schemaPaths($this->tmpDir . '/dist/foo-1.0.0/plugins/system/foo/foo.xml')
        );
    }

    public function testModuleWithoutUpdateFoldersGetsAnEmptyList()
    {
        $module = 'src/modules/mod_foo';

        $this->writeFile($module . '/mod_foo.xml', $this->manifest('module', '<files>##MODULE_FILES##</files>'));
        $this->writeFile($module . '/mod_foo.php', '<?php');

        $result = $this->buildModule('mod_foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $manifest = $this->tmpDir . '/dist/foo-1.0.0/modules/mod_foo/mod_foo.xml';

        $this->assertSame([], $this->schemaPaths($manifest));
        $this->assertStringNotContainsString('##UPDATE_SCHEMAS##', file_get_contents($manifest));
    }

    private function manifest(string $type, string $files): string
    {
        return '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<extension type="' . $type . '" method="upgrade"><version>##VERSION##</version>'
            . $files . self::MANIFEST_UPDATE . '</extension>';
    }

    private function schemaPaths(string $manifest): array
    {
        $xml = simplexml_load_file($manifest);

        $this->assertNotFalse($xml);

        $paths = [];

        foreach ($xml->xpath('/extension/update/schemas/schemapath') as $path) {
            $paths[(string) $path['type']] = (string) $path;
        }

        return $paths;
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
