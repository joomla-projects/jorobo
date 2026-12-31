<?php

/**
 * Uploads the release zip of a project in a separate process, so the test can inspect what curl writes to stderr.
 *
 * Usage: php upload.php <project base> <upload url> <token>
 */

use Joomla\Jorobo\Tasks\Deploy\Release;
use Robo\Robo;
use Symfony\Component\Console\Output\NullOutput;

require dirname(__DIR__, 3) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/bootstrap.php';

[, $base, $uploadUrl, $token] = $argv;

Robo::createDefaultContainer(null, new NullOutput());

$release = new Release(['base' => $base]);

$method = new \ReflectionMethod($release, 'uploadToGithub');
$method->invoke($release, '1.0.0', $token, $uploadUrl);
