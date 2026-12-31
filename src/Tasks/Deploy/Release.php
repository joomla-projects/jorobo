<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks\Deploy;

use Joomla\Github\Github;
use Joomla\Registry\Registry;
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

        $assets = $this->getAssetFiles();

        foreach ($assets as $asset) {
            if (!is_file($asset)) {
                return Result::error($this, 'Release asset ' . $asset . ' not found');
            }
        }

        $latest_release = $this->getLatestReleases();
        $pulls          = $this->getAllRepoPulls();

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
     * @param   string               $state   The state of the PR (default closed)
     * @param   string               $sha     The sha sum (opt)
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
        $github = $this->getGithub();

        if (!isset($this->allClosedPulls)) {
            if ($this->getJConfig()->github->changelog_source == "pr") {
                $this->allClosedPulls = $github->pulls->getList(
                    $this->getJConfig()->github->owner,
                    $this->getJConfig()->github->repository,
                    $state
                );
            } else {
                $this->allClosedPulls = $github->repositories->commits->getList(
                    $this->getJConfig()->github->owner,
                    $this->getJConfig()->github->repository,
                    $sha,
                    $path,
                    $author,
                    $since,
                    $until
                );
            }
        }

        return $this->allClosedPulls;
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

        return new Github($options);
    }

    /**
     * Get the path of the archive the build target created
     *
     * @param   ?string  $type  "zip" or "package", null to use the package if it's in the target list
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getArchivePath($type = null)
    {
        $type ??= in_array('package', explode(' ', $this->getJConfig()->target)) ? 'package' : 'zip';
        $zipfile = $this->getExtensionName() . '-' . $this->getJConfig()->version . '.zip';

        if ($type === 'package') {
            $zipfile = 'pkg-' . $zipfile;
        }

        return $this->params['base'] . '/dist/' . $zipfile;
    }

    /**
     * Get the files to upload to the release
     *
     * The assets setting is a space separated list. "zip" and "package" stand for the archives of these
     * targets, everything else is a path relative to the project root, in which ##VERSION## is replaced.
     * Without the setting, the archive of the build is uploaded.
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getAssetFiles()
    {
        $assets = array_filter(explode(' ', trim((string) ($this->getJConfig()->github->assets ?? ''))));

        if (empty($assets)) {
            return [$this->getArchivePath()];
        }

        $files = [];

        foreach ($assets as $asset) {
            if ($asset === 'zip' || $asset === 'package') {
                $files[] = $this->getArchivePath($asset);

                continue;
            }

            $files[] = $this->params['base'] . '/' . str_replace('##VERSION##', $this->getJConfig()->version, $asset);
        }

        return array_values(array_unique($files));
    }

    /**
     * Upload the release assets (by default the build Zip- or Packagefile) to GitHub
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
        foreach ($this->getAssetFiles() as $zipfilepath) {
            $this->uploadAssetToGithub($version, $githubToken, $upload_url, $zipfilepath);
        }
    }

    /**
     * Upload one file to the GitHub release
     *
     * @param   string  $version      The release version
     * @param   string  $githubToken  The github access token
     * @param   string  $upload_url   The upload URL
     * @param   string  $zipfilepath  The file to upload
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function uploadAssetToGithub($version, $githubToken, $upload_url, $zipfilepath)
    {
        $zipfile     = basename($zipfilepath);
        $contentType = strtolower(pathinfo($zipfile, PATHINFO_EXTENSION)) === 'zip' ? 'application/zip' : 'application/octet-stream';

        $filesize = filesize($zipfilepath);

        $this->printTaskInfo('Uploading ' . $zipfile . ' to the Github release: ' . $version);

        // GitHub no longer accepts the token as query parameter, it has to be sent in the Authorization header
        $uploadUrl = str_replace("{?name,label}", "?name=" . rawurlencode($zipfile), $upload_url);
        $request   = curl_init($uploadUrl);

        curl_setopt($request, CURLOPT_POST, true);
        curl_setopt($request, CURLOPT_VERBOSE, true);

        // All headers have to be set at once, a second CURLOPT_HTTPHEADER call replaces the first one
        curl_setopt($request, CURLOPT_HTTPHEADER, [
            'Authorization: token ' . $githubToken,
            'Content-Type: ' . $contentType,
            'Content-Length: ' . $filesize,
        ]);
        curl_setopt($request, CURLOPT_POSTFIELDS, file_get_contents($zipfilepath));

        $result = curl_exec($request);

        curl_close($request);

        $this->printTaskInfo(print_r($result, true));
    }
}
