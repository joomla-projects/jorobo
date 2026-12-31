<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks\Build;

use Joomla\Jorobo\Tasks\JTask;
use Robo\Contract\VerbosityThresholdInterface;

/**
 * Build base - contains methods / data used in multiple build tasks
 *
 * @package  Joomla\Jorobo\Tasks\Build
 *
 * @since    1.0
 */
abstract class Base extends JTask
{
    use \Robo\Task\Development\Tasks;

    /**
     * Media files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $mediaFiles = [];

    /**
     * Frontend files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $frontendFiles = [];

    /**
     * Api files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $apiFiles = [];

    /**
     * Backend files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $backendFiles = [];

    /**
     * Frontend language files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $frontendLanguageFiles = [];

    /**
     * Backend language files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected static $backendLanguageFiles = [];

    /**
     * Result files
     *
     * They need to be static in order to support multiple files and LANGUAGE
     *
     * @var    array
     *
     * @since  1.0
     */
    protected $resultFiles = [];

    /**
     * Add files to array
     *
     * @param   string  $type       Type (media, component etc.)
     * @param   array   $fileArray  File array
     *
     * @return  boolean
     *
     * @since   1.0
     */
    public function addFiles($type, $fileArray)
    {
        $method = 'add' . ucfirst($type) . "Files";

        if (method_exists($this, $method)) {
            $this->$method($fileArray);
        } else {
            $this->printTaskError('Missing method: ' . $method);
        }

        return true;
    }

    /**
     * Retrieve the files
     *
     * @param   string  $type  Type (media, component etc.)
     *
     * @return  mixed
     *
     * @since   1.0
     */
    public function getFiles($type)
    {
        $f = $type . 'Files';

        if (property_exists($this, $f)) {
            return self::${$f};
        }

        $this->printTaskError('Missing Files: ' . $type);

        return "";
    }

    /**
     * Adds Files / Folders to media array
     *
     * @param   array  $fileArray  Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addMediaFiles($fileArray)
    {
        self::$mediaFiles = array_merge(self::$mediaFiles, $fileArray);
    }

    /**
     * Adds Files / Folders to media array
     *
     * @param   array  $fileArray  Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addFrontendFiles($fileArray)
    {
        self::$frontendFiles = array_merge(self::$frontendFiles, $fileArray);
    }

    /**
     * Adds Files / Folders to media array
     *
     * @param   array  $fileArray  Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addApiFiles($fileArray)
    {
        self::$apiFiles = array_merge(self::$apiFiles, $fileArray);
    }

    /**
     * Adds Files / Folders to media array
     *
     * @param   array $fileArray Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addBackendFiles($fileArray)
    {
        self::$backendFiles = array_merge(self::$backendFiles, $fileArray);
    }

    /**
     * Adds Files / Folders to language array
     *
     * @param   array  $fileArray  Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addFrontendLanguageFiles($fileArray)
    {
        self::$frontendLanguageFiles = array_merge(self::$frontendLanguageFiles, $fileArray);
    }

    /**
     * Adds Files / Folders to language array
     *
     * @param   array  $fileArray  Array of files / folders
     *
     * @return  void
     *
     * @since   1.0
     */
    public function addBackendLanguageFiles($fileArray)
    {
        self::$backendLanguageFiles = array_merge(self::$backendLanguageFiles, $fileArray);
    }

    /**
     * Copies the files and maps them into an array
     *
     * @param   string  $path  Folder path
     * @param   string  $tar   Target path
     *
     * @return  array
     *
     * @since   1.0
     */
    protected function copyTarget($path, $tar)
    {
        $map = [];
        $hdl = opendir($path);

        while ($entry = readdir($hdl)) {
            $p = $path . "/" . $entry;

            // Ignore hidden files
            if (substr($entry, 0, 1) != '.') {
                if ($this->isExcluded($p)) {
                    continue;
                }

                if (is_file($p)) {
                    $map[] = ["file" => $entry];
                    $this->taskFilesystemStack()
                        ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
                        ->copy($p, $tar . "/" . $entry)
                        ->run();
                } else {
                    $map[] = ["folder" => $entry];
                    $this->copyFolder($p, $tar . "/" . $entry);
                }
            }
        }

        closedir($hdl);

        return $map;
    }

    /**
     * Copies a folder recursively, leaving out the files and folders matching the "exclude" setting
     *
     * @param   string  $source  Source folder
     * @param   string  $target  Target folder
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function copyFolder($source, $target)
    {
        $stack = $this->taskFilesystemStack()
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->mkdir($target);

        $folders = [];
        $hdl     = opendir($source);

        while (($entry = readdir($hdl)) !== false) {
            if ($entry === '.' || $entry === '..' || $this->isExcluded($source . "/" . $entry)) {
                continue;
            }

            if (is_dir($source . "/" . $entry)) {
                $folders[] = $entry;
            } else {
                $stack->copy($source . "/" . $entry, $target . "/" . $entry);
            }
        }

        closedir($hdl);

        $stack->run();

        foreach ($folders as $folder) {
            $this->copyFolder($source . "/" . $folder, $target . "/" . $folder);
        }
    }

    /**
     * Checks if a file or folder matches one of the comma-separated glob patterns of the "exclude" setting
     *
     * A pattern without a slash (e.g. "node_modules" or "*.scss") is matched against the file or folder name
     * on every level. A pattern with a slash (e.g. "media/com_foo/scss") is matched against the path relative to
     * the source folder; "*" doesn't match a slash there.
     *
     * @param   string  $path  Path of the file or folder in the source folder
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function isExcluded($path)
    {
        $patterns = array_filter(array_map('trim', explode(',', (string) ($this->getJConfig()->exclude ?? ''))));

        if (!$patterns) {
            return false;
        }

        $path   = str_replace('\\', '/', $path);
        $source = rtrim(str_replace('\\', '/', $this->getSourceFolder()), '/') . '/';

        $relative = str_starts_with($path, $source) ? substr($path, strlen($source)) : $path;

        foreach ($patterns as $pattern) {
            $pattern = trim(str_replace('\\', '/', $pattern), '/');

            if (strpos($pattern, '/') === false) {
                $matches = fnmatch($pattern, basename($path));
            } else {
                $matches = fnmatch($pattern, $relative, FNM_PATHNAME);
            }

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the result files
     *
     * @return  array
     *
     * @since   1.0
     */
    public function getResultFiles()
    {
        return $this->resultFiles;
    }

    /**
     * Set the result files
     *
     * @param   array  $resultFiles  The result of the copying
     *
     * @return  void
     *
     * @since   1.0
     */
    public function setResultFiles($resultFiles)
    {
        $this->resultFiles = $resultFiles;
    }

    /**
     * Get the current date (formatted for building)
     *
     * @return  string
     *
     * @since   1.0
     */
    public function getDate()
    {
        return date('Y-m-d');
    }

    /**
     * Generate a list of files
     *
     * @param   array  $files  Files and Folders array
     *
     * @return  string
     *
     * @since   1.0
     */
    public function generateFileList($files)
    {
        if (!count($files)) {
            return "";
        }

        $text = [];

        foreach ($files as $f) {
            foreach ($f as $type => $value) {
                $text[] = "<" . $type . ">" . $value . "</" . $type . ">";
            }
        }

        return implode("\n", $text);
    }

    /**
     * Generate a list of files
     *
     * @param   array  $files  Files and Folders array
     *
     * @return  string
     *
     * @since   1.0
     */
    public function generateLanguageFileList($files)
    {
        if (!count($files)) {
            return "";
        }

        $text = [];

        foreach ($files as $f) {
            foreach ($f as $tag => $value) {
                $text[] = '<language tag="' . $tag . '">' . $tag . "/" . $value . "</language>";
            }
        }

        return implode("\n", $text);
    }

    /**
     * Generate a list of files for plugins
     *
     * @param   array   $files   Files and Folders array
     * @param   string  $plugin  The plugin file
     *
     * @return  string
     *
     * @since   1.0
     */
    public function generatePluginFileList($files, $plugin)
    {
        if (!count($files)) {
            return "";
        }

        $text = [];

        foreach ($files as $f) {
            foreach ($f as $type => $value) {
                $p = "";

                if (
                    $value == $plugin . ".php"
                    || $value == "services"
                ) {
                    $p = ' plugin="' . $plugin . '"';
                }

                $text[] = "<" . $type . $p . ">" . $value . "</" . $type . ">";
            }
        }

        return implode("\n", $text);
    }

    /**
     * Generate a list of files for modules
     *
     * @param   array   $files   Files and Folders array
     * @param   string  $module  The module
     *
     * @return  string
     *
     * @since   1.0
     */
    public function generateModuleFileList($files, $module)
    {
        if (!count($files)) {
            return "";
        }

        $text = [];

        foreach ($files as $f) {
            foreach ($f as $type => $value) {
                $p = "";

                if ($value == $module . ".php") {
                    $p = ' module="' . $module . '"';
                }

                $text[] = "<" . $type . $p . ">" . $value . "</" . $type . ">";
            }
        }

        return implode("\n", $text);
    }

    /**
     * Create sha256 CHECKSUM file for files of an extension
     *
     * @param $folders string[] Array of relative folders to generate the checksums for
     * @param $target  string   Relative path to store the CHECKSUM file at
     *
     * @return bool
     */
    public function generateChecksum($folders, $target)
    {
        $checksums   = [];
        $readFolders = function ($folder, $root) use (&$readFolders) {
            $files = [];

            $glob = glob($folder . "/**");

            foreach ($glob as $file) {
                if (is_dir($file)) {
                    $files = array_merge($files, $readFolders($file, $root));
                } elseif (is_file($file)) {
                    $files[str_replace($root . '/', '', $file)] = hash_file('sha256', $file);
                }
            }

            return $files;
        };

        foreach ($folders as $folder) {
            $checksums = array_merge($checksums, $readFolders($this->getBuildFolder() . '/' . $folder, $this->getBuildFolder()));
        }

        $output = [];
        foreach ($checksums as $path => $checksum) {
            $output[] = $checksum . '  ' . $path;
        }

        return (bool) file_put_contents($target . '/checksums.txt', implode("\n", $output));
    }

    /**
     * Reset the files list, before build another part
     *
     * @return  void
     *
     * @since   1.0
     */
    public function resetFiles()
    {
        self::$apiFiles              = [];
        self::$backendFiles          = [];
        self::$backendLanguageFiles  = [];
        self::$frontendFiles         = [];
        self::$frontendLanguageFiles = [];
        self::$mediaFiles            = [];
    }

    /**
     * Replace Basic placeholders in file (Date, year, version)
     *
     * @param   string  $file  Path to file
     *
     * @return  void
     *
     * @since   1.0
     */
    protected function replaceInFile($file)
    {
        if (!file_exists($file)) {
            return;
        }

        $this->taskReplaceInFile($file)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from(['##DATE##', '##YEAR##', '##VERSION##'])
            ->to([$this->getDate(), date('Y'), $this->getJConfig()->version])
            ->run();
    }
}
