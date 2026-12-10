<?php
declare(strict_types=1);

// Copy to private/recipe-api.php, or a file OUTSIDE the web root and set
// RECIPE_API_CONFIG to its absolute path. Never put real credentials in this example.
return [
    'apiKey' => getenv('OPENAI_API_KEY') ?: '',
    // App ID prefix from the signed app (usually Team ID); never supplied by a caller.
    'appIdPrefix' => 'LJZ922N2DJ',
    'bundleId' => 'dk.mineopskrifter',
    // TestFlight and App Store use production. Use a separate deployment/state for Debug.
    'appAttestEnvironment' => 'production',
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
