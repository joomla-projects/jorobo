<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks;

use Robo\Contract\VerbosityThresholdInterface;
use Robo\Result;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Map extension into a Joomla installation
 *
 * @package  Joomla\Jorobo\Tasks
 *
 * @since    1.0
 */
class Map extends JTask
{
    use \Robo\Task\Development\Tasks;

    /**
     * The target folder
     *
     * @var    null|string $target
     *
     * @since  1.0
     */
    protected $target = null;

    /**
     * Admin folders
     *
     * @var    array  $adminFolders
     *
     * @since  1.0
     */
    protected $adminFolders = ['components', 'language', 'modules'];

    /**
     * Copy instead of symlinking (Windows without symlink rights)
     *
     * @var    boolean
     *
     * @since  __DEPLOY_VERSION__
     */
    protected $copyMode = false;

    /**
     * Targets that could not be mapped
     *
     * @var    string[]
     *
     * @since  __DEPLOY_VERSION__
     */
    protected $failed = [];

    /**
     * Initialize Map Task
     *
     * @param   String  $target  The target directory
     *
     * @since   1.0
     */
    public function __construct($target, $params = [])
    {
        parent::__construct($params);

        $this->target = $target;
    }

    /**
     * Maps all parts of an extension into a Joomla! installation
     *
     * @return  Result
     *
     * @since   1.0
     */
    public function run()
    {
        $this->printTaskInfo('Mapping ' . $this->getJConfig()->extension . " to " . $this->target);
        $this->printTaskInfo('OS: ' . $this->getOs() . " | Basedir: " . $this->getSourceFolder());

        if (!$this->checkFolders()) {
            return Result::error($this, 'checkFolders failed');
        }

        $this->copyMode = false;
        $this->failed   = [];

        // Check before anything in the installation is deleted
        if (!$this->canSymlink()) {
            if (!$this->isWindows()) {
                return Result::error($this, 'Symlinks can\'t be created in ' . $this->target . ', nothing was mapped');
            }

            $this->copyMode = true;
            $this->printTaskWarning(
                'Symlinks can\'t be created (enable Developer Mode or use an elevated shell). '
                . 'Copying the files instead; run map again after changing them.'
            );
        }

        $dirHandle = opendir($this->getSourceFolder());

        // Get all main dirs
        while (false !== ($element = readdir($dirHandle))) {
            if (substr($element, 0, 1) == '.') {
                continue;
            }

            $method = 'process' . ucfirst($element);

            if (method_exists($this, $method)) {
                $this->$method($this->getSourceFolder() . "/" . $element, $this->target);
            } else {
                $this->printTaskInfo('Missing method: ' . $method);
            }
        }

        closedir($dirHandle);

        if ($this->failed) {
            return Result::error($this, 'Could not map: ' . implode(', ', $this->failed));
        }

        if ($this->copyMode) {
            return Result::success($this, 'Finished copying into Joomla! (no symlink rights)');
        }

        return Result::success($this, "Finished symlinking into Joomla!");
    }

    /**
     * Process Administrator files
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processAdministrator()
    {
        $sourceFolder = $this->getSourceFolder();
        $this->processComponents($sourceFolder . '/administrator/components', $this->target . '/administrator');
        $this->processLanguage($sourceFolder . '/administrator/language', $this->target . '/administrator');
        $this->processModules($sourceFolder . '/administrator/modules', $this->target . '/administrator');
        $this->processTemplates($sourceFolder . '/administrator/templates', $this->target . '/administrator');
    }

    /**
     * Process components
     *
     * @param   String  $src  The source
     * @param   String  $to   The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processComponents($src, $to)
    {
        // Component directory
        if (is_dir($src)) {
            $dirHandle = opendir($src);

            while (false !== ($element = readdir($dirHandle))) {
                if (false !== strpos($element, 'com_')) {
                    $this->symlink($src . '/' . $element, $to . '/components/' . $element);
                }
            }
        }
    }

    /**
     * Process components
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processLanguage($src, $toDir)
    {
        if (is_dir($src)) {
            $dirHandle = opendir($src);

            while (false !== ($element = readdir($dirHandle))) {
                if (substr($element, 0, 1) != '.') {
                    if (is_dir($src . "/" . $element)) {
                        $langDirHandle = opendir($src . '/' . $element);

                        while (false !== ($file = readdir($langDirHandle))) {
                            if (is_file($src . '/' . $element . '/' . $file)) {
                                $this->printTaskInfo($file);
                                $this->symlink($src . '/' . $element . '/' . $file, $toDir . '/language/' . $element . '/' . $file);
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Process Libraries
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processLibraries($src, $toDir)
    {
        $this->linkSubdirectories($src, $toDir . "/libraries");
    }

    /**
     * Process media
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processMedia($src, $toDir)
    {
        $this->linkSubdirectories($src, $toDir . "/media");
    }

    /**
     * Link subdirectories into folder
     *
     * @param   string  $src  The source
     * @param   string  $to   The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function linkSubdirectories($src, $to)
    {
        if (is_dir($src)) {
            $dirHandle = opendir($src);

            while (false !== ($element = readdir($dirHandle))) {
                if (substr($element, 0, 1) != '.') {
                    if (is_dir($src . "/" . $element)) {
                        $this->symlink($src . "/" . $element, $to . '/' . $element);
                    }
                }
            }
        }
    }

    /**
     * Process Module
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processModules($src, $toDir)
    {
        $this->linkSubdirectories($src, $toDir . "/modules");
    }

    /**
     * Process Templates
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function processTemplates($src, $toDir)
    {
        $this->linkSubdirectories($src, $toDir . "/templates");
    }

    /**
     * Process the API application (api/components)
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function processApi($src, $toDir)
    {
        $this->processComponents($src . '/components', $toDir . '/api');
    }

    /**
     * Process Plugins
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function processPlugins($src, $toDir)
    {
        // Plugin folder /plugins
        if (is_dir($src)) {
            $dirHandle = opendir($src);

            while (false !== ($type = readdir($dirHandle))) {
                if (substr($type, 0, 1) != '.') {
                    if (is_dir($src . "/" . $type)) {
                        $this->linkSubdirectories($src . "/" . $type, $toDir . '/plugins/' . $type);
                    }
                }
            }
        }
    }

    /**
     * Process components
     *
     * @param   String  $type   The type
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function mapDir($type, $toDir)
    {
        // Check if dir exists
        if (is_dir($this->getSourceFolder())) {
            $dirHandle = opendir($this->getSourceFolder());

            while (false !== ($element = readdir($dirHandle))) {
                if (substr($element, 0, 1) != '.') {
                    $this->symlink($this->getSourceFolder() . '/' . $element, $toDir . '/' . $type . '/' . $element);
                }
            }
        }
    }

    /**
     * Symlinks files / folders
     *
     * Falls back to copying on Windows when the symlink can't be created. Failures are collected in $failed.
     *
     * @param   String  $source  The source
     * @param   String  $target  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function symlink($source, $target)
    {
        $fs = new Filesystem();

        try {
            // Removes links without following them
            $fs->remove($target);
        } catch (IOExceptionInterface $e) {
            $this->printTaskError('Error removing ' . $target . ': ' . $e->getMessage());
            $this->failed[] = $target;

            return;
        }

        if (!$this->copyMode) {
            if ($this->createSymlink($source, $target)) {
                return;
            }

            if (!$this->isWindows()) {
                $this->printTaskError('Error symlinking ' . $source . ' to ' . $target);
                $this->failed[] = $target;

                return;
            }

            $this->printTaskWarning('Symlinking ' . $target . ' failed, copying it instead');
        }

        try {
            if (is_dir($source)) {
                $fs->mirror($source, $target);
            } else {
                $fs->copy($source, $target, true);
            }
        } catch (IOExceptionInterface $e) {
            $this->printTaskError('Error copying ' . $source . ' to ' . $target . ': ' . $e->getMessage());
            $this->failed[] = $target;
        }
    }

    /**
     * Create a symlink
     *
     * @param   String  $source  The source
     * @param   String  $target  The target
     *
     * @return  boolean  True if the link was created
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function createSymlink($source, $target)
    {
        return $this->taskFileSystemStack()
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERBOSE)
            ->symlink($source, $target)
            ->run()
            ->wasSuccessful();
    }

    /**
     * Check whether symlinks can be created, by creating one in the target folder
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function canSymlink()
    {
        $dir  = is_dir($this->target) ? $this->target : sys_get_temp_dir();
        $link = $dir . '/.jorobo-symlink-probe-' . uniqid();

        if (!@symlink($this->getSourceFolder(), $link)) {
            return false;
        }

        // A link to a directory is removed with rmdir() on Windows and unlink() elsewhere
        @unlink($link) || @rmdir($link);

        return true;
    }

    /**
     * Whether we are running on Windows
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function isWindows()
    {
        return $this->getOs() === 'WIN';
    }
}
