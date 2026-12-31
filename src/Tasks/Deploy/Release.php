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

        $tagError = $this->checkTagIsNew($remote, $version);

        if ($tagError !== null) {
            return Result::error($this, $tagError);
        }

        $latest_release = $this->getLatestReleases();
        $pulls          = $this->getAllRepoPulls();

        $changes = $this->getChanges($latest_release, $pulls);

        $this->changelogUpdate($changes);

        $git = $this->taskGitStack()->stopOnFail();

        // Without changes the changelog is unchanged and there is nothing to commit
        if (!empty($changes)) {
            $git->add('CHANGELOG.md')
                ->commit("Prepare for release version " . $version);
        }

        // Push the commit that is going to be tagged, even if the release branch isn't checked out locally
        $result = $git->push($remote, 'HEAD:' . $branch)->run();

        if (!$result->wasSuccessful()) {
            return Result::error($this, 'Committing and pushing the release to ' . $remote . '/' . $branch . ' failed: ' . $result->getMessage());
        }

        $this->printTaskInfo("Creating github tag: $version");

        $result = $this->taskGitStack()
            ->stopOnFail()
            ->tag($version)
            ->push($remote, $version)
            ->run();

        if (!$result->wasSuccessful()) {
            // Remove the local tag again, so the release can be retried once the problem is solved
            $this->taskExec('git tag -d ' . escapeshellarg($version))->printOutput(false)->run();

            return Result::error($this, 'Creating and pushing the tag ' . $version . ' failed: ' . $result->getMessage());
        }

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
     * Check that the release tag exists neither locally nor on the remote
     *
     * @param   string  $remote   The git remote
     * @param   string  $version  The version, which is used as tag name
     *
     * @return  ?string  The error message or null if the tag doesn't exist yet
     *
     * @since   __DEPLOY_VERSION__
     */
    private function checkTagIsNew($remote, $version)
    {
        $tag = 'refs/tags/' . $version;

        $local = $this->taskExec('git rev-parse -q --verify ' . escapeshellarg($tag))
            ->printOutput(false)
            ->run();

        if ($local->wasSuccessful()) {
            return 'The tag ' . $version . ' already exists in the local repository';
        }

        $remoteTags = $this->taskExec('git ls-remote --tags ' . escapeshellarg($remote) . ' ' . escapeshellarg($tag))
            ->printOutput(false)
            ->run();

        if (!$remoteTags->wasSuccessful()) {
            return 'Could not read the tags of ' . $remote . ': ' . $remoteTags->getMessage();
        }

        if (trim($remoteTags->getMessage()) !== '') {
            return 'The tag ' . $version . ' already exists on ' . $remote;
        }

        return null;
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
