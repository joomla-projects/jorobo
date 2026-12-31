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

        $latest_release = $this->getLatestReleases();
        $pulls          = $this->getAllRepoPulls();

        $changes = $this->getChanges($latest_release, $pulls);

        if ($this->isDryRun()) {
            return $this->dryRun($changes);
        }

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
     * Check if the release should only be simulated
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function isDryRun()
    {
        // parse_ini_file() turns "true" into "1" and "false" into ""
        return filter_var($this->getJConfig()->github->dry_run ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Print what the release would do, without changing anything locally, in git or on GitHub
     *
     * @param   string[]  $changes  The changes since the last release
     *
     * @return  Result
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function dryRun($changes)
    {
        $version    = $this->getJConfig()->version;
        $github     = $this->getJConfig()->github;
        $archive    = $this->params['base'] . '/dist/' . $this->getArchiveFile();
        $repository = $github->owner . '/' . $github->repository;

        $this->printTaskInfo('Dry run: nothing is committed, pushed or published');

        if (empty($changes)) {
            $this->printTaskInfo('No changes since the last release, CHANGELOG.md would not be updated');
        } else {
            $this->printTaskInfo("Changes since the last release, CHANGELOG.md would be updated with:\n* " . implode("\n* ", $changes));
        }

        $this->printTaskInfo("Would commit CHANGELOG.md and push it to $github->remote $github->branch");
        $this->printTaskInfo("Would create the tag $version and push it to $github->remote");
        $this->printTaskInfo('Would create the release "' . $this->getJConfig()->extension . ' ' . $version . "\" at https://github.com/$repository/releases/tag/$version");

        if (is_file($archive)) {
            $this->printTaskInfo("Would upload $archive (" . filesize($archive) . ' bytes)');
        } else {
            $this->printTaskWarning("Would upload $archive, but the file doesn't exist");
        }

        return Result::success($this, 'Dry run finished');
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
     * Get the file name of the archive in dist/ that is uploaded to the release
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getArchiveFile()
    {
        $deploy  = explode(' ', $this->getJConfig()->target);
        $zipfile = $this->getExtensionName() . '-' . $this->getJConfig()->version . '.zip';

        if (in_array('package', $deploy)) {
            $zipfile = 'pkg-' . $zipfile;
        }

        return $zipfile;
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
        $zipfile = $this->getArchiveFile();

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
