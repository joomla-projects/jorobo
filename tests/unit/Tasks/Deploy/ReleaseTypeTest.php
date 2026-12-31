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
use Robo\ResultData;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseTypeTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-type-' . uniqid('', true);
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

    private function writeIni(?string $releaseType): void
    {
        $lines = [
            'extension = testextension',
            'version = 1.2.3',
            'source = src',
            'target = zip release',
            '[github]',
            'remote = origin',
            'branch = main',
            'token = secret',
            'owner = acme',
            'repository = testextension',
            'changelog_source = commits',
        ];

        if ($releaseType !== null) {
            $lines[] = 'release_type = ' . $releaseType;
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", $lines));
    }

    /**
     * A Release task that records the GitHub and git calls instead of executing them
     */
    private function newRelease(): Release
    {
        return new class (['base' => $this->tmpDir]) extends Release {
            public array $created = [];
            public array $git     = [];

            protected function getLatestReleases()
            {
                return false;
            }

            protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null)
            {
                return [];
            }

            protected function changelogUpdate($changes)
            {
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
                        $this->calls[] = [$name, ...$args];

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
                $releases = new class ($this->created) {
                    public function __construct(private array &$calls)
                    {
                    }

                    public function create(...$args)
                    {
                        $this->calls[] = $args;

                        return (object) ['upload_url' => 'https://uploads.example.com/assets{?name,label}'];
                    }
                };

                return (object) ['repositories' => (object) ['releases' => $releases]];
            }

            protected function uploadToGithub($version, $githubToken, $upload_url)
            {
            }
        };
    }

    // ── tests ────────────────────────────────────────────────────────────────

    #[DataProvider('provideReleaseTypes')]
    public function testReleaseTypeSetsDraftAndPrereleaseFlags(?string $releaseType, bool $draft, bool $prerelease): void
    {
        $this->writeIni($releaseType);
        $release = $this->newRelease();

        $result = $release->run();

        $this->assertTrue($result->wasSuccessful());
        $this->assertCount(1, $release->created);

        // create($owner, $repo, $tagName, $targetCommitish, $name, $body, $draft, $preRelease)
        $this->assertSame($draft, $release->created[0][6], 'draft flag');
        $this->assertSame($prerelease, $release->created[0][7], 'prerelease flag');
    }

    public static function provideReleaseTypes(): array
    {
        return [
            'not set defaults to prerelease' => [null, false, true],
            'empty defaults to prerelease'   => ['', false, true],
            'prerelease'                     => ['prerelease', false, true],
            'draft'                          => ['draft', true, false],
            'latest'                         => ['latest', false, false],
            'case-insensitive'               => ['Latest', false, false],
        ];
    }

    public function testUnknownReleaseTypeFailsBeforeAnythingIsPushed(): void
    {
        $this->writeIni('stable');
        $release = $this->newRelease();

        $result = $release->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('release_type', $result->getMessage());
        $this->assertSame([], $release->git, 'nothing may be committed, tagged or pushed');
        $this->assertSame([], $release->created, 'no release may be created');
    }
}
