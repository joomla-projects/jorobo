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
use Robo\Result;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-' . uniqid('', true);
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

    private function newRelease(string $changelogSource = 'pr'): FakeGithubRelease
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', <<<INI
            extension = foo
            version = 1.2.0
            source = src
            target = zip release

            [github]
            remote = origin
            branch = develop
            token = secret-token
            owner = joomla-projects
            repository = foo
            changelog_source = {$changelogSource}
            INI);

        return new FakeGithubRelease(['base' => $this->tmpDir]);
    }

    private static function pull(string $title, ?string $mergedAt): object
    {
        return (object) ['title' => $title, 'merged_at' => $mergedAt];
    }

    private static function commit(string $message, string $date): object
    {
        return (object) ['commit' => (object) ['message' => $message, 'committer' => (object) ['date' => $date]]];
    }

    public function testChangesFromPullRequestsMergedAfterTheLatestRelease(): void
    {
        $release                = $this->newRelease('pr');
        $release->latestRelease = (object) ['published_at' => '2026-06-01T00:00:00Z'];
        $release->pulls         = [
            self::pull('Merged before the release', '2026-05-01T00:00:00Z'),
            self::pull('Merged after the release', '2026-07-01T00:00:00Z'),
            self::pull('Closed without merging', null),
            self::pull('Also merged after the release', '2026-08-01T00:00:00Z'),
        ];

        $result = $release->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame(
            ['Merged after the release', 'Also merged after the release'],
            $release->changelogChanges
        );
    }

    public function testAllMergedPullRequestsWithoutAPreviousRelease(): void
    {
        $release        = $this->newRelease('pr');
        $release->pulls = [
            self::pull('First change', '2026-05-01T00:00:00Z'),
            self::pull('Closed without merging', null),
            self::pull('Second change', '2026-07-01T00:00:00Z'),
        ];

        $release->run();

        $this->assertSame(['First change', 'Second change'], $release->changelogChanges);
    }

    public function testChangesFromCommitsUseTheFirstLineOfTheMessage(): void
    {
        $release                = $this->newRelease('commits');
        $release->latestRelease = (object) ['published_at' => '2026-06-01T00:00:00Z'];
        $release->pulls         = [
            self::commit("Old commit\n\nBody", '2026-05-01T00:00:00Z'),
            self::commit("  New commit  \n\nWith a body", '2026-07-01T00:00:00Z'),
            self::commit('Another new commit', '2026-08-01T00:00:00Z'),
        ];

        $release->run();

        $this->assertSame(['New commit', 'Another new commit'], $release->changelogChanges);
    }

    public function testReleaseIsCreatedForTheVersionWithTheChangesAsBody(): void
    {
        $release        = $this->newRelease('pr');
        $release->pulls = [
            self::pull('First change', '2026-05-01T00:00:00Z'),
            self::pull('Second change', '2026-07-01T00:00:00Z'),
        ];

        $release->run();

        $this->assertCount(1, $release->createdReleases);

        [$owner, $repository, $tag, , $name, $body] = $release->createdReleases[0];

        $this->assertSame('joomla-projects', $owner);
        $this->assertSame('foo', $repository);
        $this->assertSame('1.2.0', $tag);
        $this->assertSame('foo 1.2.0', $name);
        $this->assertSame("# Changelog: \n\n* First change\n* Second change", $body);
    }

    public function testTheVersionIsTaggedAndTheTagPushed(): void
    {
        $release = $this->newRelease('pr');

        $release->run();

        $this->assertContains(['tag', ['1.2.0']], $release->gitCalls);
        $this->assertContains(['push', ['origin', '1.2.0']], $release->gitCalls);
    }

    public function testTheBuildIsUploadedToTheCreatedRelease(): void
    {
        $release = $this->newRelease('pr');

        $release->run();

        $this->assertSame(
            [['1.2.0', 'secret-token', FakeGithubRelease::UPLOAD_URL]],
            $release->uploads
        );
    }
}

/**
 * Release task which records the GitHub, git and upload calls instead of executing them
 */
class FakeGithubRelease extends Release
{
    public const UPLOAD_URL = 'https://uploads.github.com/repos/joomla-projects/foo/releases/1/assets{?name,label}';

    /** @var false|object */
    public $latestRelease = false;

    /** @var object[] */
    public array $pulls = [];

    /** @var ?string[] */
    public ?array $changelogChanges = null;

    /** @var array[] */
    public array $createdReleases = [];

    /** @var array[] */
    public array $gitCalls = [];

    /** @var array[] */
    public array $uploads = [];

    protected function getLatestReleases()
    {
        return $this->latestRelease;
    }

    protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null)
    {
        return $this->pulls;
    }

    protected function changelogUpdate($changes)
    {
        $this->changelogChanges = $changes;
    }

    protected function getGithub()
    {
        $releases = new class ($this) {
            public function __construct(private FakeGithubRelease $task)
            {
            }

            public function create(...$args)
            {
                $this->task->createdReleases[] = $args;

                return (object) ['upload_url' => FakeGithubRelease::UPLOAD_URL];
            }
        };

        return (object) ['repositories' => (object) ['releases' => $releases]];
    }

    protected function uploadToGithub($version, $githubToken, $upload_url)
    {
        $this->uploads[] = [$version, $githubToken, $upload_url];
    }

    protected function taskGitStack($pathToGit = 'git')
    {
        return new class ($this) {
            public function __construct(private FakeGithubRelease $task)
            {
            }

            public function __call($method, $args)
            {
                $this->task->gitCalls[] = [$method, $args];

                return $this;
            }

            public function run()
            {
                return Result::success($this->task);
            }
        };
    }
}
