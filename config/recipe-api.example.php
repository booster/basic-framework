<?php
declare(strict_types=1);

// Copy to private/recipe-api.php, or a file OUTSIDE the web root and set
// RECIPE_API_CONFIG to its absolute path. Never put real credentials in this example.
return [
    'apiKey' => getenv('OPENAI_API_KEY') ?: '',
    // Generate a 32-byte random owner token; only its SHA-256 hash belongs here.
    // The raw access token is NOT the OpenAI API key.
    'clients' => ['owner' => 'REPLACE_WITH_64_CHARACTER_LOWERCASE_SHA256_HASH'],
    'stateDirectory' => dirname(__DIR__) . '/storage/recipe-api',
    'model' => 'gpt-6-luna',
    'requestsPerMinute' => 2,
    'requestsPerDay' => 20,
    'globalDailyLimit' => 50,
    'globalLifetimeLimit' => 100,
    'timeoutSeconds' => 90,
    // Leave false on the webhotel. Local HTTP is only for local development.
    'local' => false,
];
