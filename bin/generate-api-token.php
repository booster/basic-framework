<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
fwrite(STDOUT, "Owner access token (keep private; do not commit or log):\n" . $token . "\n");
fwrite(STDOUT, "SHA-256 hash for the server clients configuration:\n" . hash('sha256', $token) . "\n");
