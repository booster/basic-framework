<?php
declare(strict_types=1);

namespace Basic\Http\Middleware;

use Basic\Http\Routing\RouteDispatcher;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class RouteMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        /** @var RouteDispatcher $route_dispatcher */
        $route_dispatcher = $this->container->get(RouteDispatcher::class);

        return $route_dispatcher->dispatch($request) ?? $handler->handle($request);
    }
}
