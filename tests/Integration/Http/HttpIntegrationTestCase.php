<?php
declare(strict_types=1);

namespace Integration\Http;

use Basic\Bootstrap\BootstrapApp;
use Basic\Http\Middleware\BasicMiddlewareHandler;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;

abstract class HttpIntegrationTestCase extends TestCase
{
    protected function dispatch(
        string $method,
        string $uri,
        array $headers = [],
        ?string $body = null,
        array $queryParams = [],
    ): ResponseInterface {
        $request = new ServerRequest($method, $uri, $headers);

        if ($body !== null) {
            $request = $request->withBody(Stream::create($body));
        }

        if ($queryParams !== []) {
            $request = $request->withQueryParams($queryParams);
        }

        return $this->getRequestHandler()->handle($request);
    }

    private function getRequestHandler(): BasicMiddlewareHandler
    {
        $app = new BootstrapApp();
        $reflection = new \ReflectionClass($app);
        $property = $reflection->getProperty('container');
        $property->setAccessible(true);

        /** @var ContainerInterface $container */
        $container = $property->getValue($app);

        return $container->get(BasicMiddlewareHandler::class);
    }
}
