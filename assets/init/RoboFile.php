<?php

/**
 * This is project's console commands configuration for Robo task runner.
 *
 * Download robo.phar from http://robo.li/robo.phar and type in the root of the repo: $ php robo.phar
 * Or do: $ composer update, and afterwards you will be able to execute robo like $ php vendor/bin/robo
 *
 * @package     Joomla.Site
 * @subpackage  RoboFile
 *
 * @copyright   Copyright (C) 2005 - 2016 Open Source Matters, Inc. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\Jorobo\Tasks\Tasks as loadReleaseTasks;
use Robo\Result;
use Robo\Tasks;

require_once 'vendor/autoload.php';

if (!defined('JPATH_BASE')) {
    define('JPATH_BASE', __DIR__);
}

/**
 * Modern php task runner for Joomla! Browser Automated Tests execution
 *
 * @package  RoboFile
 *
 * @since    1.0
 */
class RoboFile extends Tasks
{
    // Load tasks from composer, see composer.json
    use loadReleaseTasks;

    /**
     * Constructor
     */
    public function __construct()
    {
        // Set default timezone (so no warnings are generated if it is not set)
        date_default_timezone_set('UTC');

        // Abort on the first failing task, so that commands exit with a non-zero code
        $this->stopOnFail(true);
    }

    /**
     * Build the joomla extension package
     *
     * @param   array  $params  Additional params
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     */
    public function build($params = ['dev' => false]): Result
    {
        if (!file_exists('jorobo.ini')) {
            $this->_copy('jorobo.dist.ini', 'jorobo.ini');
        }

        return $this->task(\Joomla\Jorobo\Tasks\Build::class, $params)->run();
    }

    /**
     * Update copyright headers for this project. (Set the text up in the jorobo.ini)
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     */
    public function headers(): Result
    {
        if (!file_exists('jorobo.ini')) {
            $this->_copy('jorobo.dist.ini', 'jorobo.ini');
        }

        return $this->task(\Joomla\Jorobo\Tasks\CopyrightHeader::class)->run();
    }

    /**
     * Update Version __DEPLOY_VERSION__ in Component. (Set the version up in the jorobo.ini)
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     */
    public function bump(): Result
    {
        return $this->task(\Joomla\Jorobo\Tasks\BumpVersion::class)->run();
    }

    /**
     * Map into Joomla installation.
     *
     * @param   String  $target  The target joomla instance
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     *
     */
    public function map($target): Result
    {
        return $this->task(\Joomla\Jorobo\Tasks\Map::class, $target)->run();
    }

    /**
     * Generate joomla.asset.json files
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     */
    public function assetJSON(): Result
    {
        if (!file_exists('jorobo.ini')) {
            $this->_copy('jorobo.dist.ini', 'jorobo.ini');
        }

        return $this->task(\Joomla\Jorobo\Tasks\AssetJSON::class)->run();
    }

    /**
     * Generate/extend changelog.xml
     *
     * @return  Result
     * @since   __DEPLOY_VERSION__
     */
    public function changelog(): Result
    {
        if (!file_exists('jorobo.ini')) {
            $this->_copy('jorobo.dist.ini', 'jorobo.ini');
        }

        return $this->task(\Joomla\Jorobo\Tasks\Changelog::class)->run();
    }
}
