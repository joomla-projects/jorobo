<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Release;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseAssetNameTest extends TestCase
{
    use TestTasksTrait;

    private const UPLOAD_URL = 'https://uploads.github.com/repos/acme/testextension/releases/1/assets{?name,label}';

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-asset-' . uniqid('', true);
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

    private function uploadUrl(array $githubSettings): string
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = TestExtension',
            'version = 1.2.3',
            'source = src',
            'target = zip release',
            '[github]',
            'owner = acme',
            'repository = testextension',
            ...$githubSettings,
        ]));

        $release = new Release(['base' => $this->tmpDir]);
        $method  = new \ReflectionMethod($release, 'getAssetUploadUrl');

        return $method->invoke($release, self::UPLOAD_URL, 'testextension-1.2.3.zip');
    }

    // ── tests ────────────────────────────────────────────────────────────────

    #[DataProvider('provideAssetSettings')]
    public function testAssetNameAndLabel(array $settings, string $expectedQuery): void
    {
        $this->assertSame(
            'https://uploads.github.com/repos/acme/testextension/releases/1/assets' . $expectedQuery,
            $this->uploadUrl($settings)
        );
    }

    public static function provideAssetSettings(): array
    {
        return [
            'defaults to the archive name without label' => [
                [],
                '?name=testextension-1.2.3.zip',
            ],
            'empty settings' => [
                ['asset_name =', 'asset_label ='],
                '?name=testextension-1.2.3.zip',
            ],
            'fixed name' => [
                ['asset_name = testextension.zip'],
                '?name=testextension.zip',
            ],
            'name with placeholders' => [
                ['asset_name = ##EXTENSION##_v##VERSION##.zip'],
                '?name=TestExtension_v1.2.3.zip',
            ],
            'label only' => [
                ['asset_label = "Installable package"'],
                '?name=testextension-1.2.3.zip&label=Installable%20package',
            ],
            'name and label with placeholders and special characters' => [
                ['asset_name = ##EXTENSION##.zip', 'asset_label = "##EXTENSION## ##VERSION## & more"'],
                '?name=TestExtension.zip&label=TestExtension%201.2.3%20%26%20more',
            ],
        ];
    }
}
