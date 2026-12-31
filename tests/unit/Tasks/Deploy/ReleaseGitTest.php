<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Github\Github;
use Joomla\Http\Http;
use Joomla\Http\Response;
use Joomla\Http\TransportInterface;
use Joomla\Jorobo\Tasks\Deploy\Release;
use Joomla\Jorobo\Tasks\JTask;
use Joomla\Registry\Registry;
use Joomla\Uri\UriInterface;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseGitTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    private string $workDir;

    private string $remoteDir;

    private string $cwd;

    /**
     * The paths of the requests sent to the GitHub API
     */
    private \ArrayObject $requests;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->cwd       = getcwd();
        $this->tmpDir    = sys_get_temp_dir() . '/jorobo-release-git-' . uniqid('', true);
        $this->remoteDir = $this->tmpDir . '/remote.git';
        $this->workDir   = $this->tmpDir . '/work';
        $this->requests  = new \ArrayObject();

        mkdir($this->tmpDir, 0777, true);

        $this->git($this->tmpDir, 'init -q --bare remote.git');
        $this->git($this->tmpDir, 'clone -q remote.git work');
        $this->configureClone($this->workDir);
        $this->git($this->workDir, 'checkout -q -b main');
        $this->git($this->workDir, 'commit -q --allow-empty -m Initial');
        $this->git($this->workDir, 'push -q origin main');

        mkdir($this->workDir . '/dist');
        file_put_contents($this->workDir . '/dist/testextension-1.0.0.zip', 'zip content');
        file_put_contents($this->workDir . '/.git/info/exclude', "jorobo.ini\ndist/\n");
        file_put_contents($this->workDir . '/jorobo.ini', implode("\n", [
            'extension = testextension',
            'version = 1.0.0',
            'source = src',
            'target = zip',
            '[github]',
            'remote = origin',
            'branch = main',
            'owner = owner',
            'repository = repo',
            'token = token',
            'changelog_source = commits',
        ]));

        // The git commands of the release run in the current directory
        chdir($this->workDir);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        // Git creates its object files read-only, which prevents deleting them on Windows
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            chmod($file->getPathname(), 0666);
        }

        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setValue(null, null);
    }

    private function git(string $dir, string $command): string
    {
        exec('git -C ' . escapeshellarg($dir) . ' ' . $command . ' 2>&1', $output, $exitCode);

        $this->assertSame(0, $exitCode, 'git ' . $command . ': ' . implode("\n", $output));

        return trim(implode("\n", $output));
    }

    private function configureClone(string $dir): void
    {
        $this->git($dir, 'config user.email "test@example.com"');
        $this->git($dir, 'config user.name "Test User"');
        $this->git($dir, 'config commit.gpgsign false');
        $this->git($dir, 'config tag.gpgsign false');
    }

    private function remoteRef(string $ref): string
    {
        exec('git -C ' . escapeshellarg($this->remoteDir) . ' rev-parse -q --verify ' . escapeshellarg($ref), $output);

        return trim(implode("\n", $output));
    }

    /**
     * Creates a Release task that doesn't talk to GitHub, the given commits are the changes of the release
     */
    private function createRelease(array $commits = []): Release
    {
        $transport = new class ($this->requests) implements TransportInterface {
            public function __construct(private \ArrayObject $requests)
            {
            }

            public function request($method, UriInterface $uri, $data = null, array $headers = [], $timeout = null, $userAgent = null)
            {
                $this->requests[] = $method . ' ' . $uri->getPath();

                $response = new Response();
                $response->getBody()->write(json_encode(['id' => 1, 'upload_url' => 'http://127.0.0.1:1/assets{?name,label}']));

                return $response->withStatus(201);
            }

            public static function isSupported()
            {
                return true;
            }
        };

        $release = new class (['base' => $this->workDir]) extends Release {
            public Github $github;

            public array $commits = [];

            protected function getLatestReleases()
            {
                return false;
            }

            protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', \DateTimeInterface $since = null, \DateTimeInterface $until = null)
            {
                return $this->commits;
            }

            protected function getGithub()
            {
                return $this->github;
            }

            protected function uploadToGithub($version, $githubToken, $upload_url)
            {
            }
        };

        $release->github  = new Github(new Registry(), new Http([], $transport));
        $release->commits = json_decode(json_encode($commits));

        return $release;
    }

    public function testExistingLocalTagStopsTheRelease(): void
    {
        $this->git($this->workDir, 'tag 1.0.0');

        $result = $this->createRelease()->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('already exists', $result->getMessage());
        $this->assertCount(0, $this->requests);
        $this->assertSame('', $this->remoteRef('refs/tags/1.0.0'));
    }

    public function testExistingRemoteTagStopsTheRelease(): void
    {
        $this->git($this->workDir, 'tag 1.0.0');
        $this->git($this->workDir, 'push -q origin 1.0.0');
        $this->git($this->workDir, 'tag -d 1.0.0');
        $this->git($this->workDir, 'commit -q --allow-empty -m Second');

        $result = $this->createRelease()->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('already exists on origin', $result->getMessage());
        $this->assertCount(0, $this->requests);
        $this->assertNotSame($this->git($this->workDir, 'rev-parse HEAD'), $this->remoteRef('refs/heads/main'));
    }

    public function testRejectedPushStopsTheRelease(): void
    {
        // Somebody else pushed to the release branch in the meantime
        $this->git($this->tmpDir, 'clone -q -b main remote.git other');
        $this->configureClone($this->tmpDir . '/other');
        $this->git($this->tmpDir . '/other', 'commit -q --allow-empty -m Other');
        $this->git($this->tmpDir . '/other', 'push -q origin main');

        $this->git($this->workDir, 'commit -q --allow-empty -m Local');

        $result = $this->createRelease()->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertCount(0, $this->requests);
        $this->assertSame('', $this->remoteRef('refs/tags/1.0.0'));
    }

    public function testReleasePushesHeadAndTag(): void
    {
        // The release is made from a local branch with another name than the release branch
        $this->git($this->workDir, 'checkout -q -b local-work');
        $this->git($this->workDir, 'commit -q --allow-empty -m "Add feature"');

        $result = $this->createRelease([
            ['commit' => ['message' => 'Add feature', 'committer' => ['date' => '2026-06-01T00:00:00Z']]],
        ])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $head = $this->git($this->workDir, 'rev-parse HEAD');

        $this->assertSame('Prepare for release version 1.0.0', $this->git($this->workDir, 'log -1 --format=%s'));
        $this->assertSame($head, $this->remoteRef('refs/heads/main'));
        $this->assertSame($head, $this->remoteRef('refs/tags/1.0.0^{commit}'));
        $this->assertContains('POST /repos/owner/repo/releases', (array) $this->requests);
    }

    public function testReleaseWithoutChangesPushesTheTag(): void
    {
        $result = $this->createRelease()->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame('Initial', $this->git($this->workDir, 'log -1 --format=%s'));
        $this->assertSame($this->git($this->workDir, 'rev-parse HEAD'), $this->remoteRef('refs/tags/1.0.0^{commit}'));
    }
}
