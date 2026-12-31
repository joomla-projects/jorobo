<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks\Deploy;

use Joomla\Github\Github;
use Joomla\Http\Http;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;
use Joomla\Uri\Uri;
use Robo\Result;

/**
 * Release build package to github
 *
 * @package  Joomla\Jorobo\Tasks\Deploy
 *
 * @since    1.0
 */
class Release extends Base
{
    /**
     * Number of items GitHub returns per page at most
     *
     * @var    integer
     *
     * @since  __DEPLOY_VERSION__
     */
    private const PER_PAGE = 100;

    private $allClosedPulls;

    /**
     * Release the build package on GitHub
     *
     * @return  Result
     *
     * @since   1.0
     */
    public function run()
    {
        $version    = $this->getJConfig()->version;
        $remote     = $this->getJConfig()->github->remote;
        $branch     = $this->getJConfig()->github->branch;
        $owner      = $this->getJConfig()->github->owner;
        $repository = $this->getJConfig()->github->repository;

        $this->printTaskInfo('Creating package ' . $this->getJConfig()->extension . " " . $this->getJConfig()->version);

        $latest_release = $this->getLatestReleases();
        $since          = $latest_release ? new \DateTimeImmutable($latest_release->published_at) : null;
        $pulls          = $this->getAllRepoPulls('closed', '', '', '', $since);

        $changes = $this->getChanges($latest_release, $pulls);

        $this->changelogUpdate($changes);

        $this->taskGitStack()
            ->add('CHANGELOG.md')
            ->commit("Prepare for release version " . $version)
            ->push($remote, $branch)
            ->run();

        $this->printTaskInfo("Creating github tag: $version");

        $this->taskGitStack()
            ->stopOnFail()
            ->tag($version)
            ->push($remote, $version)
            ->run();

        $this->printTaskInfo("Tag created: $version and published at $owner/$repository");

        $this->printTaskInfo("Creating the release at: https://github.com/$owner/$repository/releases/tag/$version");

        $github           = $this->getGithub();
        $changesInRelease = "# Changelog: \n\n* " . implode("\n* ", $changes);

        $response = $github->repositories->releases->create(
            $owner,
            $repository,
            (string) $version,
            '',
            $this->getJConfig()->extension . " " . $version,
            $changesInRelease,
            false,
            true
        );

        $this->printTaskInfo(print_r($repository, true));

        $this->uploadToGithub($version, $this->getJConfig()->github->token, $response->upload_url);

        return Result::success($this);
    }

    /**
     * Get the Changes
     *
     * @param   object  $latest_release  Latest release
     * @param   array   $pulls           Pulls
     *
     * @return  array
     *
     * @since   1.0
     */
    private function getChanges($latest_release, $pulls)
    {
        $changes = [];

        $fromPulls = $this->getJConfig()->github->changelog_source == "pr";

        // Pull requests are listed by their last update, list them by merge date (newest first) like the commits
        if ($fromPulls) {
            usort($pulls, fn ($a, $b) => strcmp((string) $b->merged_at, (string) $a->merged_at));
        }

        foreach ($pulls as $pull) {
            if ($fromPulls) {
                // Closed but unmerged pull requests are not part of the release
                if (empty($pull->merged_at)) {
                    continue;
                }

                $date = $pull->merged_at;
            } else {
                $date = $pull->commit->committer->date;
            }

            if (!$latest_release || strtotime($date) > strtotime($latest_release->published_at)) {
                if ($fromPulls) {
                    $changes[] = $pull->title;
                } else {
                    $message   = explode("\n", $pull->commit->message);
                    $changes[] = trim($message[0]);
                }
            }
        }

        return $changes;
    }

    /**
     * Get the latest release
     *
     * @return  false|object
     *
     * @since   1.0
     */
    protected function getLatestReleases()
    {
        $github     = $this->getGithub();
        $owner      = $this->getJConfig()->github->owner;
        $repository = $this->getJConfig()->github->repository;

        $this->printTaskInfo('Get latest Release commit ' . $owner . "/" . $repository);

        try {
            $latest_release = $github->repositories->releases->get(
                $owner,
                $repository,
                'latest'
            );
        } catch (\Exception $e) {
            $this->printTaskInfo($owner . "/" . $repository . " has no Release");

            return false;
        }

        return $latest_release;
    }

    /**
     * Get all repository pulls for the changelog
     *
     * All pages are read. Commits are read from the given branch, pull requests from the ones merged into the
     * configured branch.
     *
     * @param   string               $state   The state of the PR (default closed)
     * @param   string               $sha     The branch or sha to read the commits from (default: the configured branch)
     * @param   string               $path    The path (opt)
     * @param   string               $author  The author (opt)
     * @param   ?\DateTimeInterface  $since   Changes since (opt)
     * @param   ?\DateTimeInterface  $until   Changes until (opt)
     *
     * @return  mixed
     *
     * @since   1.0
     */
    protected function getAllRepoPulls($state = 'closed', $sha = '', $path = '', $author = '', \DateTimeInterface $since = null, \DateTimeInterface $until = null)
    {
        if (isset($this->allClosedPulls)) {
            return $this->allClosedPulls;
        }

        $owner      = $this->getJConfig()->github->owner;
        $repository = $this->getJConfig()->github->repository;
        $branch     = (string) ($this->getJConfig()->github->branch ?? '');

        // GitHub expects ISO 8601 in UTC; a "+00:00" offset would not survive the query string unencoded
        $toUtc = fn (?\DateTimeInterface $date) => $date
            ? (new \DateTimeImmutable('@' . $date->getTimestamp()))->format('Y-m-d\TH:i:s\Z')
            : '';

        if ($this->getJConfig()->github->changelog_source == "pr") {
            $query = ['state' => $state, 'sort' => 'updated', 'direction' => 'desc'];

            if ($branch !== '') {
                $query['base'] = $branch;
            }

            // A pull request merged after $since was updated after it as well, so stop at the first page
            // that ends with a pull request updated before $since.
            $isLastPage = fn (array $pulls) => $since !== null
                && strtotime(end($pulls)->updated_at) < $since->getTimestamp();

            $this->allClosedPulls = $this->getAllPages('/repos/' . $owner . '/' . $repository . '/pulls', $query, $isLastPage);
        } else {
            $query = array_filter([
                'sha'    => $sha !== '' ? $sha : $branch,
                'path'   => $path,
                'author' => $author,
                'since'  => $toUtc($since),
                'until'  => $toUtc($until),
            ], fn ($value) => $value !== '');

            $this->allClosedPulls = $this->getAllPages('/repos/' . $owner . '/' . $repository . '/commits', $query);
        }

        return $this->allClosedPulls;
    }

    /**
     * Get all pages of a GitHub API list
     *
     * @param   string     $path        The API path
     * @param   array      $query       The query parameters
     * @param   ?callable  $isLastPage  Optional callback, which gets the items of a page and returns true if no
     *                                  further page is needed
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \RuntimeException
     */
    private function getAllPages($path, array $query = [], ?callable $isLastPage = null)
    {
        $http  = $this->getHttpClient();
        $items = [];

        for ($page = 1; ; $page++) {
            $uri = new Uri('https://api.github.com' . $path);

            foreach ($query + ['per_page' => self::PER_PAGE, 'page' => $page] as $name => $value) {
                $uri->setVar($name, $value);
            }

            $response = $http->get($uri);
            $body     = json_decode((string) $response->getBody());

            if ($response->getStatusCode() !== 200 || !\is_array($body)) {
                throw new \RuntimeException(
                    'Reading ' . $path . ' from GitHub failed (HTTP ' . $response->getStatusCode() . '): '
                    . ($body->message ?? 'Invalid response')
                );
            }

            $items = array_merge($items, $body);

            if (\count($body) < self::PER_PAGE || ($isLastPage && $isLastPage($body))) {
                return $items;
            }
        }
    }

    /**
     * Updates changelog with the changes since the last release
     *
     * @param   string[]  $changes  The changes
     *
     * @return  void
     *
     * @since   1.0
     */
    protected function changelogUpdate($changes)
    {
        if (!empty($changes)) {
            $this->taskChangelog()
                ->changes($changes)
                ->version($this->getJConfig()->version)
                ->run();
        }
    }

    /**
     * Get Github
     *
     * @return  Github
     *
     * @since   1.0
     */
    protected function getGithub()
    {
        $options = new Registry();
        $options->set('gh.token', (string) $this->getJConfig()->github->token);

        return new Github($options, $this->getHttpClient());
    }

    /**
     * Get the HTTP client for the GitHub API, authenticated with the configured token
     *
     * @return  Http
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getHttpClient()
    {
        return (new HttpFactory())->getHttp([
            'userAgent' => 'JoRobo',
            'headers'   => [
                'Accept'        => 'application/vnd.github+json',
                'Authorization' => 'token ' . $this->getJConfig()->github->token,
            ],
        ]);
    }

    /**
     * Upload build Zip- or Packagefile to GitHub
     *
     * @param   string  $version      The release version
     * @param   string  $githubToken  The github access token
     * @param   string  $upload_url   The upload URL
     *
     * @return  void
     *
     * @since   1.0
     */
    protected function uploadToGithub($version, $githubToken, $upload_url)
    {
        $deploy  = explode(' ', $this->getJConfig()->target);
        $zipfile = $this->getExtensionName() . '-' . $this->getJConfig()->version . '.zip';

        if (in_array('package', $deploy)) {
            $zipfile = 'pkg-' . $zipfile;
        }

        $zipfilepath = $this->params['base'] . '/dist/' . $zipfile;

        $filesize = filesize($zipfilepath);

        $this->printTaskInfo('Uploading the Extension package to the Github release: ' . $version);

        // GitHub no longer accepts the token as query parameter, it has to be sent in the Authorization header
        $uploadUrl = str_replace("{?name,label}", "?name=" . rawurlencode($zipfile), $upload_url);
        $request   = curl_init($uploadUrl);

        curl_setopt($request, CURLOPT_POST, true);
        curl_setopt($request, CURLOPT_VERBOSE, true);

        // All headers have to be set at once, a second CURLOPT_HTTPHEADER call replaces the first one
        curl_setopt($request, CURLOPT_HTTPHEADER, [
            'Authorization: token ' . $githubToken,
            'Content-Type: application/zip',
            'Content-Length: ' . $filesize,
        ]);
        curl_setopt($request, CURLOPT_POSTFIELDS, file_get_contents($zipfilepath));

        $result = curl_exec($request);

        curl_close($request);

        $this->printTaskInfo(print_r($result, true));
    }
}
