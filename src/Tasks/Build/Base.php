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
                if (
                    isset($this->getJConfig()->exclude)
                    && in_array($entry, explode(',', $this->getJConfig()->exclude))
                ) {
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
                    $this->taskCopyDir([$p => $tar . "/" . $entry])
                        ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
                        ->run();
                }
            }
        }

        closedir($hdl);

        return $map;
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

    /**
     * Replace the manifest element placeholders with the values of the [manifest] section in the jorobo.ini
     *
     * ##UPDATESERVERS##, ##CHANGELOGURL##, ##DLID## and ##BLOCK_CHILD_UNINSTALL## become the complete elements,
     * or nothing if the corresponding setting is empty.
     *
     * @param   string  $file  Path to the manifest
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function replaceManifestElements($file)
    {
        if (!file_exists($file)) {
            return;
        }

        $elements = $this->getManifestElements();

        $this->taskReplaceInFile($file)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from(array_keys($elements))
            ->to(array_values($elements))
            ->run();
    }

    /**
     * Get the manifest elements configured in the [manifest] section of the jorobo.ini, keyed by placeholder
     *
     * @return  string[]
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getManifestElements()
    {
        $config = (array) ($this->getJConfig()->manifest ?? []);
        $value  = function ($key) use ($config) {
            return htmlspecialchars(trim((string) ($config[$key] ?? '')), ENT_QUOTES | ENT_XML1);
        };

        $elements = [
            '##UPDATESERVERS##'         => '',
            '##CHANGELOGURL##'          => '',
            '##DLID##'                  => '',
            '##BLOCK_CHILD_UNINSTALL##' => '',
        ];

        if ($value('updateserver') !== '') {
            $type = $value('updateserver_type') ?: 'extension';
            $name = $value('updateserver_name') ?: htmlspecialchars($this->getJConfig()->extension, ENT_QUOTES | ENT_XML1);

            // No whitespace between the server tags, Joomla doesn't accept it
            $elements['##UPDATESERVERS##'] = '<updateservers><server type="' . $type . '" name="' . $name . '">'
                . $value('updateserver') . '</server></updateservers>';
        }

        if ($value('changelogurl') !== '') {
            $elements['##CHANGELOGURL##'] = '<changelogurl>' . $value('changelogurl') . '</changelogurl>';
        }

        if ($value('dlid_prefix') !== '') {
            $elements['##DLID##'] = '<dlid prefix="' . $value('dlid_prefix') . '" suffix="' . $value('dlid_suffix') . '"/>';
        }

        if (filter_var($config['block_child_uninstall'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $elements['##BLOCK_CHILD_UNINSTALL##'] = '<blockChildUninstall>true</blockChildUninstall>';
        }

        return $elements;
    }
}
