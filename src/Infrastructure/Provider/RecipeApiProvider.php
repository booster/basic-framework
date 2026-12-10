<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Provider;

use Basic\Contracts\Container\ContainerBuilderInterface;
use Basic\Contracts\Provider\BasicProviderInterface;
use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Contracts\Recipe\RecipeExtractorInterface;
use Basic\Http\Controller\RecipeApiHealth;
use Basic\Http\Controller\RecipeExtraction;
use Basic\Http\Middleware\RecipeApiMiddleware;
use Basic\Infrastructure\Recipe\CurlOpenAITransport;
use Basic\Infrastructure\Recipe\OpenAIRecipeExtractor;
use function DI\autowire;

final class RecipeApiProvider implements BasicProviderInterface
{
    public function register(ContainerBuilderInterface $builder): void
    {
        $builder->addDefinitions([
            RecipeApiMiddleware::class => autowire(),
            RecipeApiHealth::class => autowire(),
            RecipeExtraction::class => autowire(),
            RecipeExtractorInterface::class => autowire(OpenAIRecipeExtractor::class),
            OpenAITransportInterface::class => autowire(CurlOpenAITransport::class),
        ]);
    }
}
