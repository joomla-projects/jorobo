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
use PHPUnit\Framework\TestCase;
use Robo\ResultData;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseAssetsTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-assets-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist', 0777, true);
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

    private function writeIni(string $target, ?string $assets): void
    {
        $lines = [
            'extension = TestExtension',
            'version = 1.2.3',
            'source = src',
            'target = ' . $target,
            '[github]',
            'remote = origin',
            'branch = main',
            'token = secret',
            'owner = acme',
            'repository = testextension',
            'changelog_source = commits',
        ];

        if ($assets !== null) {
            $lines[] = 'assets = "' . $assets . '"';
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", $lines));
    }

    private function createFiles(string ...$files): void
    {
        foreach ($files as $file) {
            file_put_contents($this->tmpDir . '/' . $file, 'content');
        }
    }

    /**
     * A Release task that records the git commands and uploaded files instead of executing them
     */
    private function newRelease(): Release
    {
        return new class (['base' => $this->tmpDir]) extends Release {
            public array $git      = [];
            public array $uploaded = [];

            protected function getLatestReleases()
            {
                return false;
            }

            protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null)
            {
                return [];
            }

            protected function taskGitStack($pathToGit = 'git')
            {
                $git = &$this->git;

                return new class ($git) {
                    public function __construct(private array &$calls)
                    {
                    }

                    public function __call($name, $args)
                    {
                        $this->calls[] = $name;

                        return $this;
                    }

                    public function run()
                    {
                        return new ResultData(ResultData::EXITCODE_OK);
                    }
                };
            }

            protected function getGithub()
            {
                $releases = new class () {
                    public function create(...$args)
                    {
                        return (object) ['upload_url' => 'https://uploads.example.com/assets{?name,label}'];
                    }
                };

                return (object) ['repositories' => (object) ['releases' => $releases]];
            }

            protected function uploadAssetToGithub($version, $githubToken, $upload_url, $zipfilepath)
            {
                $this->uploaded[] = $zipfilepath;
            }
        };
    }

    private function relative(array $paths): array
    {
        return array_map(fn ($path) => substr($path, strlen($this->tmpDir) + 1), $paths);
    }

    // ── tests ────────────────────────────────────────────────────────────────

    public function testDefaultUploadsTheZip(): void
    {
        $this->writeIni('zip release', null);
        $this->createFiles('dist/testextension-1.2.3.zip');
        $release = $this->newRelease();

        $this->assertTrue($release->run()->wasSuccessful());
        $this->assertSame(['dist/testextension-1.2.3.zip'], $this->relative($release->uploaded));
    }

    public function testDefaultUploadsThePackage(): void
    {
        $this->writeIni('zip package release', null);
        $this->createFiles('dist/testextension-1.2.3.zip', 'dist/pkg-testextension-1.2.3.zip');
        $release = $this->newRelease();

        $this->assertTrue($release->run()->wasSuccessful());
        $this->assertSame(['dist/pkg-testextension-1.2.3.zip'], $this->relative($release->uploaded));
    }

    public function testUploadsZipPackageAndFurtherFiles(): void
    {
        $this->writeIni('zip package release', 'zip package dist/checksums-##VERSION##.txt CHANGELOG.md');
        $this->createFiles(
            'dist/testextension-1.2.3.zip',
            'dist/pkg-testextension-1.2.3.zip',
            'dist/checksums-1.2.3.txt',
            'CHANGELOG.md'
        );
        $release = $this->newRelease();

        $this->assertTrue($release->run()->wasSuccessful());
        $this->assertSame(
            [
                'dist/testextension-1.2.3.zip',
                'dist/pkg-testextension-1.2.3.zip',
                'dist/checksums-1.2.3.txt',
                'CHANGELOG.md',
            ],
            $this->relative($release->uploaded)
        );
    }

    public function testDuplicateAssetsAreUploadedOnce(): void
    {
        $this->writeIni('zip release', 'zip  zip');
        $this->createFiles('dist/testextension-1.2.3.zip');
        $release = $this->newRelease();

        $this->assertTrue($release->run()->wasSuccessful());
        $this->assertSame(['dist/testextension-1.2.3.zip'], $this->relative($release->uploaded));
    }

    public function testMissingAssetFailsBeforeAnythingIsPushed(): void
    {
        $this->writeIni('zip release', 'zip package');
        $this->createFiles('dist/testextension-1.2.3.zip');
        $release = $this->newRelease();

        $result = $release->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('pkg-testextension-1.2.3.zip', $result->getMessage());
        $this->assertSame([], $release->git, 'nothing may be committed, tagged or pushed');
        $this->assertSame([], $release->uploaded);
    }
}
