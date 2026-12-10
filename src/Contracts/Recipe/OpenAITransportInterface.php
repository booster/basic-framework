<?php
declare(strict_types=1);

namespace Basic\Contracts\Recipe;

use Basic\Infrastructure\Recipe\RecipeApiConfiguration;

interface OpenAITransportInterface
{
    public function post(array $payload, RecipeApiConfiguration $config): array;
}
