<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tasks\Build;

use Robo\Contract\VerbosityThresholdInterface;
use Robo\Result;

/**
 * Class Module
 *
 * @package  Joomla\Jorobo\Tasks\Build
 *
 * @since    1.0
 */
class Module extends Base
{
    use Tasks;

    protected $modName = null;

    protected $source = null;

    protected $target = null;

    /**
     * Relative path (within source/build folder) the module lives under
     *
     * @var    string
     *
     * @since  1.0
     */
    protected $relativePath = 'modules';

    /**
     * Initialize Build Task
     *
     * @param   string  $modName  Name of the module
     * @param   array   $params   Optional params. Set 'basepath' (as done for admin
     *                            modules in Extension::run()) to build an administrator module.
     *
     * @since   1.0
     */
    public function __construct($modName, $params = [])
    {
        parent::__construct($params);

        // Reset files - > new module
        $this->resetFiles();

        $this->modName = str_starts_with($modName, 'mod_') ? $modName : 'mod_' . $modName;

        if (isset($params['basepath'])) {
            $this->relativePath = 'administrator/modules';
        }

        $this->source = $this->getSourceFolder() . "/" . $this->relativePath . "/" . $this->modName;
        $this->target = $this->getBuildFolder() . "/" . $this->relativePath . "/" . $this->modName;
    }

    /**
     * Build the package
     *
     * @return  Result
     *
     * @since   1.0
     */
    public function run()
    {
        $this->printTaskInfo('Building module: ' . $this->modName);

        // Prepare directories
        $this->prepareDirectories();

        $files         = $this->copyTarget($this->source, $this->target);
        $checksumFiles = [$this->relativePath . '/' . $this->modName];

        // Build media (relative path)
        $media = $this->buildMedia("media/" . $this->modName, $this->modName, $this->params);
        $media->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERBOSE)
            ->run();

        $mediaFiles = $media->getResultFiles();
        $this->addFiles('media', $mediaFiles);

        if (count($mediaFiles) > 0) {
            $checksumFiles[] = 'media/' . $this->modName;
        }

        // Build language files for the module
        $this->buildLanguage($this->modName, $this->params)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERBOSE)
            ->run();

        // Add CHECKSUM file to manifest
        $files[]      = ['file' => 'checksums.txt'];

        // Update XML and script.php
        $this->createInstaller($files);

        // Generate CHECKSUM file
        $this->generateChecksum($checksumFiles, $this->target);

        $this->printTaskSuccess('Finished building module: ' . $this->modName);

        return Result::success($this);
    }

    /**
     * Prepare the directory structure
     *
     * @return  void
     *
     * @since   1.0
     */
    private function prepareDirectories()
    {
        $this->taskFilesystemStack()
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->mkdir($this->target)
            ->run();
    }

    /**
     * Generate the installer xml file for the module
     *
     * @param   array  $files  The module files
     *
     * @return  void
     *
     * @since   1.0
     */
    private function createInstaller($files)
    {
        $this->printTaskInfo("Creating module installer");

        $xmlFile = $this->target . "/" . $this->modName . ".xml";

        // Version & Date Replace
        $this->replaceInFile($xmlFile);

        // Files and folders
        $f = $this->generateModuleFileList($files, $this->modName);

        $this->taskReplaceInFile($xmlFile)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from('##MODULE_FILES##')
            ->to($f)
            ->run();

        // Language files
        $languageFiles = $this->relativePath == 'administrator/modules' ? 'backendLanguage' : 'frontendLanguage';
        $f             = $this->generateLanguageFileList($this->getFiles($languageFiles));

        $this->taskReplaceInFile($xmlFile)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from('##LANGUAGE_FILES##')
            ->to($f)
            ->run();

        // Language files inside the module folder
        $this->taskReplaceInFile($xmlFile)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from('##EXTENSION_LANGUAGE_FILES##')
            ->to($this->generateExtensionLanguageFileList($this->source))
            ->run();

        // Media files
        $f = $this->generateFileList($this->getFiles('media'));

        $this->taskReplaceInFile($xmlFile)
            ->setVerbosityThreshold(VerbosityThresholdInterface::VERBOSITY_VERY_VERBOSE)
            ->from('##MEDIA_FILES##')
            ->to($f)
            ->run();
    }
}
