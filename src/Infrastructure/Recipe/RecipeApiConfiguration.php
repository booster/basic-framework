<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;

final readonly class RecipeApiConfiguration
{
    public const MAX_IMAGE_BYTES = 6 * 1024 * 1024;
    public const MAX_TOTAL_IMAGE_BYTES = 16 * 1024 * 1024;
    public const MAX_REQUEST_BYTES = 17 * 1024 * 1024;
    public const MAX_PIXELS = 12_000_000;

    public function __construct(
        public string $apiKey,
        public array $clients,
        public string $stateDirectory,
        public string $model = 'gpt-6-luna',
        public int $requestsPerMinute = 2,
        public int $requestsPerDay = 20,
        public int $globalDailyLimit = 50,
        public int $globalLifetimeLimit = 100,
        public int $timeoutSeconds = 90,
        public string $openAIBaseUrl = 'https://api.openai.com/v1',
        public bool $local = false,
    ) {
        if ($apiKey === '' || $clients === [] || !str_starts_with($stateDirectory, '/')
            || $model === '' || min($requestsPerMinute, $requestsPerDay, $globalDailyLimit, $globalLifetimeLimit) < 1
            || $timeoutSeconds < 1 || $timeoutSeconds > 120) {
            throw new RecipeApiException(503, 'service_unconfigured', 'The extraction service is not configured.');
        }
        foreach ($clients as $id => $hash) {
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $id)
                || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                throw new RecipeApiException(503, 'service_unconfigured', 'The extraction service is not configured.');
            }
        }
        if ($openAIBaseUrl !== 'https://api.openai.com/v1'
            && (!$local || !preg_match('#^http://127\.0\.0\.1:[0-9]+(?:/[a-zA-Z0-9/_-]+)?$#D', $openAIBaseUrl))) {
            throw new RecipeApiException(503, 'service_unconfigured', 'The upstream service address is not allowed.');
        }
    }
}
