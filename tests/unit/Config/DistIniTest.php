<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that the sample configuration files contain all top-level keys the tasks read.
 */
class DistIniTest extends TestCase
{
    public static function distIniProvider(): array
    {
        $root = dirname(__DIR__, 3);

        return [
            'shipped by init' => [$root . '/assets/init/jorobo.dist.ini'],
            'repository'      => [$root . '/jorobo.dist.ini'],
        ];
    }

    /**
     * The CI workflow replaces the repository's jorobo.dist.ini with the one of the weblinks checkout,
     * so a missing file is skipped instead of failing.
     */
    private function readIni(string $file): array
    {
        if (!is_file($file)) {
            $this->markTestSkipped($file . " does not exist");
        }

        $config = parse_ini_file($file, true);

        $this->assertIsArray($config);

        return $config;
    }

    #[DataProvider('distIniProvider')]
    public function testContainsAllTopLevelKeys(string $file): void
    {
        $config = $this->readIni($file);

        // Read by JTask, Build, Build\Base (exclude) and Changelog (type)
        foreach (['extension', 'version', 'source', 'target', 'type', 'exclude'] as $key) {
            $this->assertArrayHasKey($key, $config, 'Missing key "' . $key . '" in ' . $file);
            $this->assertIsNotArray($config[$key], '"' . $key . '" must be a top-level key in ' . $file);
        }
    }

    #[DataProvider('distIniProvider')]
    public function testTypeIsAJoomlaExtensionType(string $file): void
    {
        $config = $this->readIni($file);

        $this->assertContains(
            $config['type'],
            ['component', 'module', 'plugin', 'template', 'library', 'package', 'file']
        );
    }
}
