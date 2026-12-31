<?php

/**
 * Router for the PHP built-in web server that stands in for the GitHub release asset upload endpoint.
 *
 * The first path segment is the HTTP status to answer with, e.g. /422/repos/o/r/releases/1/assets.
 */

$status = (int) explode('/', trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/'))[0];

http_response_code($status);
header('Content-Type: application/json');

if ($status === 201) {
    echo json_encode(['id' => 1, 'name' => $_GET['name'] ?? '', 'state' => 'uploaded']);
} else {
    echo json_encode(['message' => 'Validation Failed', 'errors' => [['code' => 'already_exists']]]);
}
