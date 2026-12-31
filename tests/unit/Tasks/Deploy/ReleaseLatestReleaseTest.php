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

class ReleaseLatestReleaseTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-latest-' . uniqid('', true);
        mkdir($this->tmpDir, 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = testextension',
            'version = 1.2.0',
            'source = src',
            'target = zip',
            '[github]',
            'owner = owner',
            'repository = repo',
            'token = token',
            'changelog_source = pr',
        ]));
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
     * Creates a Release task whose GitHub client answers from the given routes (path => [status, body])
     */
    private function createRelease(array $routes): Release
    {
        $transport = new class ($routes) implements TransportInterface {
            public function __construct(private array $routes)
            {
            }

            public function request($method, UriInterface $uri, $data = null, array $headers = [], $timeout = null, $userAgent = null)
            {
                [$status, $body] = $this->routes[$uri->getPath()] ?? [404, ['message' => 'Not Found']];

                $response = new Response();
                $response->getBody()->write(json_encode($body));

                return $response->withStatus($status);
            }

            public static function isSupported()
            {
                return true;
            }
        };

        $release = new class (['base' => $this->tmpDir]) extends Release {
            public Github $github;

            protected function getGithub()
            {
                return $this->github;
            }
        };

        $release->github = new Github(new Registry(), new Http([], $transport));

        return $release;
    }

    private function getLatestRelease(Release $release): mixed
    {
        return (new \ReflectionMethod($release, 'getLatestReleases'))->invoke($release);
    }

    public function testPrereleaseIsFoundAsPreviousRelease(): void
    {
        // JoRobo creates its releases as prereleases, which /releases/latest doesn't return
        $release = $this->createRelease([
            '/repos/owner/repo/releases' => [200, [
                ['tag_name' => '1.1.0', 'draft' => false, 'prerelease' => true, 'published_at' => '2026-06-01T10:00:00Z'],
                ['tag_name' => '1.0.0', 'draft' => false, 'prerelease' => true, 'published_at' => '2026-01-01T10:00:00Z'],
            ]],
        ]);

        $latest = $this->getLatestRelease($release);

        $this->assertIsObject($latest);
        $this->assertSame('1.1.0', $latest->tag_name);
    }

    public function testDraftsAreIgnored(): void
    {
        $release = $this->createRelease([
            '/repos/owner/repo/releases' => [200, [
                ['tag_name' => '1.2.0', 'draft' => true, 'prerelease' => false, 'published_at' => null],
                ['tag_name' => '1.0.0', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-01-01T10:00:00Z'],
                ['tag_name' => '1.1.0', 'draft' => false, 'prerelease' => true, 'published_at' => '2026-06-01T10:00:00Z'],
            ]],
        ]);

        $latest = $this->getLatestRelease($release);

        $this->assertIsObject($latest);
        $this->assertSame('1.1.0', $latest->tag_name);
    }

    public function testNoReleaseReturnsFalse(): void
    {
        $release = $this->createRelease([
            '/repos/owner/repo/releases' => [200, []],
        ]);

        $this->assertFalse($this->getLatestRelease($release));
    }
}
