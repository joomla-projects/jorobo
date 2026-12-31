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
        $this->processManifests($sourceFolder . '/administrator/manifests', $this->target . '/administrator');
    }

    /**
     * Process the extension manifests in administrator/manifests
     *
     * Joomla keeps the manifests of packages, file extensions and libraries in administrator/manifests/<type>.
     * Every file and folder in there (e.g. pkg_foo.xml and the package's script folder) is linked individually,
     * because the folders also hold the manifests of other extensions.
     *
     * @param   String  $src    The source
     * @param   String  $toDir  The target
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function processManifests($src, $toDir)
    {
        if (!is_dir($src)) {
            return;
        }

        $dirHandle = opendir($src);

        while (false !== ($type = readdir($dirHandle))) {
            if (substr($type, 0, 1) == '.' || !is_dir($src . '/' . $type)) {
                continue;
            }

            $typeHandle = opendir($src . '/' . $type);

            while (false !== ($element = readdir($typeHandle))) {
                if (substr($element, 0, 1) != '.') {
                    $this->symlink($src . '/' . $type . '/' . $element, $toDir . '/manifests/' . $type . '/' . $element);
                }
            }

            closedir($typeHandle);
        }

        closedir($dirHandle);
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
     * @param   String  $source  The source
     * @param   String  $target  The target
     *
     * @return  void
     *
     * @since   1.0
     */
    private function symlink($source, $target)
    {
        if (file_exists($target)) {
            if (is_dir($target)) {
                $this->_deleteDir($target);
            } else {
                unlink($target);
            }
        }

        try {
            $this->taskFileSystemStack()
                ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERBOSE)
                ->symlink($source, $target)
                ->run();
        } catch (\Exception $e) {
            $this->printTaskError('Error symlinking: ' . $e->getMessage());
        }
    }
}
