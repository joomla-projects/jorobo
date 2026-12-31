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

class ReleaseDryRunTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-dry-run-' . uniqid('', true);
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

    private function writeIni(?string $dryRun): void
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

        if ($dryRun !== null) {
            $lines[] = 'dry_run = ' . $dryRun;
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", $lines));
    }

    /**
     * A Release task that records every call that changes something instead of executing it
     */
    private function newRelease(): Release
    {
        return new class (['base' => $this->tmpDir]) extends Release {
            public array $calls = [];

            protected function getLatestReleases()
            {
                return false;
            }

            protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null)
            {
                return [
                    (object) ['commit' => (object) [
                        'message'   => "Add the frobnicator\n\nLonger description",
                        'committer' => (object) ['date' => '2026-01-01T00:00:00Z'],
                    ]],
                ];
            }

            protected function changelogUpdate($changes)
            {
                $this->calls[] = 'changelog';
            }

            protected function taskGitStack($pathToGit = 'git')
            {
                $calls = &$this->calls;

                return new class ($calls) {
                    public function __construct(private array &$calls)
                    {
                    }

                    public function __call($name, $args)
                    {
                        $this->calls[] = 'git ' . $name;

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
                $releases = new class ($this->calls) {
                    public function __construct(private array &$calls)
                    {
                    }

                    public function create(...$args)
                    {
                        $this->calls[] = 'create release';

                        return (object) ['upload_url' => 'https://uploads.example.com/assets{?name,label}'];
                    }
                };

                return (object) ['repositories' => (object) ['releases' => $releases]];
            }

            protected function uploadToGithub($version, $githubToken, $upload_url)
            {
                $this->calls[] = 'upload';
            }
        };
    }

    // ── tests ────────────────────────────────────────────────────────────────

    public function testDryRunChangesNothing(): void
    {
        $this->writeIni('true');
        file_put_contents($this->tmpDir . '/dist/testextension-1.2.3.zip', 'zip');
        $release = $this->newRelease();

        $result = $release->run();

        $this->assertTrue($result->wasSuccessful());
        $this->assertSame([], $release->calls, 'a dry run must not update the changelog, run git or write to GitHub');
    }

    public function testDryRunPrintsWhatWouldHappen(): void
    {
        $this->writeIni('true');
        file_put_contents($this->tmpDir . '/dist/testextension-1.2.3.zip', 'zip');

        $this->newRelease()->run();

        $this->assertOutputContains('Add the frobnicator');
        $this->assertOutputContains('push it to origin main');
        $this->assertOutputContains('Would create the tag 1.2.3');
        $this->assertOutputContains('https://github.com/acme/testextension/releases/tag/1.2.3');
        $this->assertOutputContains('testextension-1.2.3.zip (3 bytes)');
    }

    public function testDryRunWarnsAboutMissingArchive(): void
    {
        $this->writeIni('true');

        $this->assertTrue($this->newRelease()->run()->wasSuccessful());

        $this->assertOutputContains("testextension-1.2.3.zip, but the file doesn't exist");
    }

    public function testWithoutDryRunTheReleaseIsPublished(): void
    {
        $this->writeIni('false');
        $release = $this->newRelease();

        $release->run();

        $this->assertContains('changelog', $release->calls);
        $this->assertContains('git push', $release->calls);
        $this->assertContains('create release', $release->calls);
        $this->assertContains('upload', $release->calls);
    }
}
