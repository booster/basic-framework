<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;

final class RecipeApiConfigurationLoader
{
    public function load(): RecipeApiConfiguration
    {
        $path = getenv('RECIPE_API_CONFIG') ?: dirname(__DIR__, 3) . '/private/recipe-api.php';
        if (!str_starts_with($path, '/') || !is_file($path)) {
            throw new RecipeApiException(503, 'service_unconfigured', 'The extraction service is not configured.');
        }
        $values = require $path;
        if (!is_array($values)) {
            throw new RecipeApiException(503, 'service_unconfigured', 'The extraction service is not configured.');
        }
        return new RecipeApiConfiguration(...$values);
    }
}
