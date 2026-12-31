<?php

/**
 * Router for the PHP built-in web server that stands in for the GitHub release asset upload endpoint.
 *
 * Answers every request with 201 Created and a minimal asset object.
 */

http_response_code(201);
header('Content-Type: application/json');

echo json_encode(['id' => 1, 'name' => $_GET['name'] ?? '', 'state' => 'uploaded']);
