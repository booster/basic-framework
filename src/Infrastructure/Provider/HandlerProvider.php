<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Provider;

use Basic\Contracts\Container\ContainerBuilderInterface;
use Basic\Contracts\Provider\BasicProviderInterface;
use Basic\Http\Handler\GetHandler;
use Basic\Http\Handler\PostHandler;
use function DI\autowire;

class HandlerProvider implements BasicProviderInterface
{
    public function register(ContainerBuilderInterface $builder): void
    {
        $builder->addDefinitions([
            'GET' => autowire(GetHandler::class),
            'POST' => autowire(PostHandler::class),
        ]);
    }
}
