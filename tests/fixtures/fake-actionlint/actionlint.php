<?php

/**
 * Stand-in for actionlint in the CICommand tests: records its arguments and fails if a file contains "BROKEN".
 */

$args = array_slice($argv, 1);
file_put_contents(getcwd() . '/actionlint-args.txt', implode("\n", $args));

foreach ($args as $arg) {
    if (is_file($arg) && str_contains(file_get_contents($arg), 'BROKEN')) {
        echo $arg . ':1:1: something is broken [syntax-check]' . PHP_EOL;

        exit(1);
    }
}

exit(0);
