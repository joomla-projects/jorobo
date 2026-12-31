<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks;

use Robo\Result;

/**
 * Remove the links that the Map task created in a Joomla installation
 *
 * Only symlinks that point to the matching file or folder of the extension source are removed. Real files and
 * folders, and links pointing somewhere else, are left alone.
 *
 * @package  Joomla\Jorobo\Tasks
 *
 * @since    __DEPLOY_VERSION__
 */
class Unmap extends Map
{
    /**
     * Number of links removed
     *
     * @var    integer
     *
     * @since  __DEPLOY_VERSION__
     */
    private $removed = 0;

    /**
     * Links that could not be removed
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private $failed = [];

    /**
     * Removes all links of an extension from a Joomla! installation
     *
     * @return  Result
     *
     * @since   __DEPLOY_VERSION__
     */
    public function run()
    {
        $this->printTaskInfo('Removing links of ' . $this->getJConfig()->extension . ' from ' . $this->target);

        if (!$this->checkFolders()) {
            return Result::error($this, 'checkFolders failed');
        }

        $this->removed = 0;
        $this->failed  = [];

        $this->processSourceFolder();

        if ($this->failed) {
            return Result::error($this, 'Could not remove: ' . implode(', ', $this->failed));
        }

        return Result::success($this, 'Removed ' . $this->removed . ' link(s) from Joomla!');
    }

    /**
     * Removes the link at $target if it points to $source
     *
     * @param   String  $source  The source
     * @param   String  $target  The target
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function symlink($source, $target)
    {
        if (!is_link($target)) {
            if (file_exists($target)) {
                $this->printTaskInfo('Skipping ' . $target . ', it is not a link');
            }

            return;
        }

        if (realpath($target) !== realpath($source)) {
            $this->printTaskInfo('Skipping ' . $target . ', it does not point to ' . $source);

            return;
        }

        // On Windows a link to a directory has to be removed with rmdir()
        if (!@unlink($target) && !@rmdir($target)) {
            $this->printTaskError('Could not remove ' . $target);
            $this->failed[] = $target;

            return;
        }

        $this->removed++;
    }
}
