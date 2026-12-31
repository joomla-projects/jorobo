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
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Runs the release against a local git repository with a bare repository as remote;
 * only the GitHub API calls are replaced.
 */
class ReleaseTagTest extends TestCase
{
    use TestTasksTrait;

    private string $baseDir;
    private string $repoDir;
    private string $remoteDir;
    private string $cwd;

    // ── lifecycle ────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->baseDir   = sys_get_temp_dir() . '/jorobo-release-tag-' . uniqid('', true);
        $this->repoDir   = $this->baseDir . '/repo';
        $this->remoteDir = $this->baseDir . '/remote.git';

        mkdir($this->repoDir . '/src', 0777, true);

        $this->git($this->baseDir, 'init -q --bare remote.git');
        $this->git($this->repoDir, 'init -q -b main');
        $this->git($this->repoDir, 'config user.email "test@example.com"');
        $this->git($this->repoDir, 'config user.name "Test User"');
        $this->git($this->repoDir, 'config tag.gpgSign false');
        $this->git($this->repoDir, 'commit -q --allow-empty -m "Initial commit"');
        $this->git($this->repoDir, 'remote add origin ' . escapeshellarg($this->remoteDir));

        // The git commands of the release run in the current directory
        $this->cwd = getcwd();
        chdir($this->repoDir);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        // Git creates its object files read-only, which prevents deleting them on Windows
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->baseDir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            chmod($file->getPathname(), 0666);
        }

        (new Filesystem())->remove($this->baseDir);
        $this->resetJConfig();
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    private function git(string $dir, string $command): string
    {
        exec('git -C ' . escapeshellarg($dir) . ' ' . $command . ' 2>&1', $output);

        return trim(implode("\n", $output));
    }

    private function writeIni(array $githubSettings): void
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
            ...$githubSettings,
        ];

        file_put_contents($this->repoDir . '/jorobo.ini', implode("\n", $lines));
    }

    private function runRelease(): void
    {
        $release = new class (['base' => $this->repoDir]) extends Release {
            protected function getLatestReleases()
            {
                return false;
            }

            protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null)
            {
                return [];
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

            protected function uploadToGithub($version, $githubToken, $upload_url)
            {
            }
        };

        $this->assertTrue($release->run()->wasSuccessful());
    }

    // ── tests ────────────────────────────────────────────────────────────────

    public function testLightweightTagByDefault(): void
    {
        $this->writeIni([]);

        $this->runRelease();

        $this->assertSame('commit', $this->git($this->remoteDir, 'cat-file -t 1.2.3'));
    }

    public function testAnnotatedTagWithDefaultMessage(): void
    {
        $this->writeIni(['annotated_tag = true']);

        $this->runRelease();

        $this->assertSame('tag', $this->git($this->remoteDir, 'cat-file -t 1.2.3'), 'the pushed tag must be annotated');
        $this->assertSame('testextension 1.2.3', $this->git($this->remoteDir, 'tag -l --format="%(contents:subject)" 1.2.3'));
    }

    public function testAnnotatedTagWithCustomMessage(): void
    {
        $this->writeIni(['annotated_tag = true', 'tag_message = "Release ##VERSION## of ##EXTENSION##"']);

        $this->runRelease();

        $this->assertSame('tag', $this->git($this->remoteDir, 'cat-file -t 1.2.3'));
        $this->assertSame('Release 1.2.3 of testextension', $this->git($this->remoteDir, 'tag -l --format="%(contents:subject)" 1.2.3'));
    }

    public function testTagMessageWithoutAnnotatedTagIsIgnored(): void
    {
        $this->writeIni(['annotated_tag = false', 'tag_message = "Release ##VERSION##"']);

        $this->runRelease();

        $this->assertSame('commit', $this->git($this->remoteDir, 'cat-file -t 1.2.3'));
    }
}
