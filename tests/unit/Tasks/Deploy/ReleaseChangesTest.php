<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Http\Http;
use Joomla\Http\Response;
use Joomla\Http\TransportInterface;
use Joomla\Jorobo\Tasks\Deploy\Release;
use Joomla\Jorobo\Tasks\JTask;
use Joomla\Uri\UriInterface;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseChangesTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    /**
     * The query parameters of every request sent to GitHub
     */
    private \ArrayObject $requests;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir   = sys_get_temp_dir() . '/jorobo-release-changes-' . uniqid('', true);
        $this->requests = new \ArrayObject();
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setValue(null, null);
    }

    /**
     * Creates a Release task whose GitHub API answers with the given list, split into pages of 100 items
     */
    private function createRelease(string $changelogSource, array $items): Release
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = testextension',
            'version = 1.2.0',
            'source = src',
            'target = zip',
            '[github]',
            'owner = owner',
            'repository = repo',
            'branch = release-branch',
            'token = token',
            'changelog_source = ' . $changelogSource,
        ]));

        $transport = new class ($items, $this->requests) implements TransportInterface {
            public function __construct(private array $items, private \ArrayObject $requests)
            {
            }

            public function request($method, UriInterface $uri, $data = null, array $headers = [], $timeout = null, $userAgent = null)
            {
                parse_str((string) $uri->getQuery(), $query);
                $this->requests[] = ['path' => $uri->getPath()] + $query;

                $perPage = (int) ($query['per_page'] ?? 30);
                $page    = (int) ($query['page'] ?? 1);

                $response = new Response();
                $response->getBody()->write(json_encode(\array_slice($this->items, ($page - 1) * $perPage, $perPage)));

                return $response->withStatus(200);
            }

            public static function isSupported()
            {
                return true;
            }
        };

        $release = new class (['base' => $this->tmpDir]) extends Release {
            public TransportInterface $transport;

            protected function getHttpClient()
            {
                return new Http([], $this->transport);
            }
        };

        $release->transport = $transport;

        return $release;
    }

    private function getChanges(Release $release, $latestRelease): array
    {
        // Like run(): read the changes since the publication of the latest release
        $since = $latestRelease ? new \DateTimeImmutable($latestRelease->published_at) : null;
        $pulls = (new \ReflectionMethod($release, 'getAllRepoPulls'))->invoke($release, 'closed', '', '', '', $since);

        return (new \ReflectionMethod($release, 'getChanges'))->invoke($release, $latestRelease, $pulls);
    }

    private static function commit(int $number, string $date): array
    {
        return ['commit' => ['message' => 'Commit ' . $number . "\n\nBody", 'committer' => ['date' => $date]]];
    }

    private static function pull(int $number, ?string $mergedAt, string $updatedAt): array
    {
        return ['title' => 'PR ' . $number, 'merged_at' => $mergedAt, 'updated_at' => $updatedAt];
    }

    public function testAllPagesOfCommitsOfTheBranchAreUsed(): void
    {
        $commits = [];

        for ($i = 250; $i > 0; $i--) {
            $commits[] = self::commit($i, sprintf('2026-06-01T%02d:%02d:00Z', intdiv($i, 60), $i % 60));
        }

        $changes = $this->getChanges($this->createRelease('commits', $commits), false);

        $this->assertCount(250, $changes);
        $this->assertSame('Commit 250', $changes[0]);
        $this->assertSame('Commit 1', $changes[249]);

        $this->assertCount(3, $this->requests);

        foreach ($this->requests as $request) {
            $this->assertSame('/repos/owner/repo/commits', $request['path']);
            $this->assertSame('release-branch', $request['sha']);
        }
    }

    public function testCommitsAreRequestedSinceTheLatestRelease(): void
    {
        $latestRelease = (object) ['published_at' => '2026-05-01T00:00:00Z'];

        $this->getChanges($this->createRelease('commits', [self::commit(1, '2026-06-01T00:00:00Z')]), $latestRelease);

        $this->assertCount(1, $this->requests);
        $this->assertSame('2026-05-01T00:00:00Z', $this->requests[0]['since']);
    }

    public function testAllPullRequestsMergedSinceTheLatestReleaseAreUsed(): void
    {
        $latestRelease = (object) ['published_at' => '2026-05-01T00:00:00Z'];
        $pulls         = [];

        // 150 pull requests merged after the latest release, the oldest one was created long before it
        for ($i = 150; $i > 0; $i--) {
            $date    = sprintf('2026-06-%02dT%02d:%02d:00Z', 1 + intdiv($i, 60), intdiv($i, 60), $i % 60);
            $pulls[] = self::pull($i, $date, $date);
        }

        // A closed but unmerged pull request and pull requests merged before the latest release
        $pulls[] = self::pull(1000, null, '2026-05-15T00:00:00Z');

        for ($i = 0; $i < 200; $i++) {
            $pulls[] = self::pull(2000 + $i, '2026-04-01T00:00:00Z', '2026-04-01T00:00:00Z');
        }

        $changes = $this->getChanges($this->createRelease('pr', $pulls), $latestRelease);

        $this->assertCount(150, $changes);
        $this->assertSame('PR 150', $changes[0]);
        $this->assertSame('PR 1', $changes[149]);

        // The second page ends with pull requests updated before the latest release, there is no need for a third one
        $this->assertCount(2, $this->requests);

        foreach ($this->requests as $request) {
            $this->assertSame('/repos/owner/repo/pulls', $request['path']);
            $this->assertSame('closed', $request['state']);
            $this->assertSame('release-branch', $request['base']);
            $this->assertSame('updated', $request['sort']);
            $this->assertSame('desc', $request['direction']);
        }
    }

    public function testPullRequestsAreOrderedByMergeDate(): void
    {
        $pulls = [
            self::pull(1, '2026-06-01T00:00:00Z', '2026-06-10T00:00:00Z'),
            self::pull(2, '2026-06-05T00:00:00Z', '2026-06-05T00:00:00Z'),
        ];

        $changes = $this->getChanges($this->createRelease('pr', $pulls), false);

        $this->assertSame(['PR 2', 'PR 1'], $changes);
    }
}
