<?php
declare(strict_types=1);

namespace Unit\Http\Response\Responder;

use Basic\Contracts\Http\ResponderInterface;
use Basic\Http\Response\Responder\HtmlResponder;
use Basic\Http\Response\Responder\JsonResponder;
use Basic\Http\Response\Responder\ResponderFactory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(ResponderFactory::class)]
#[UsesClass(HtmlResponder::class)]
#[UsesClass(JsonResponder::class)]
final class ResponderFactoryTest extends TestCase
{
    public function testReturnsJsonResponderForJsonAcceptHeader(): void
    {
        // Arrange
        $jsonResponder = new FactoryJsonResponderStub();
        $htmlResponder = new FactoryHtmlResponderStub();
        $container = new ResponderFactoryContainerStub($htmlResponder, $jsonResponder);
        $factory = new ResponderFactory($container);
        $request = (new ServerRequest('GET', '/'))->withHeader('Accept', 'application/json');

        // Act
        $responder = $factory->getResponder($request);

        // Assert
        self::assertSame($jsonResponder, $responder);
    }

    public function testDefaultsToHtmlResponderWhenAcceptIsMissing(): void
    {
        // Arrange
        $jsonResponder = new FactoryJsonResponderStub();
        $htmlResponder = new FactoryHtmlResponderStub();
        $container = new ResponderFactoryContainerStub($htmlResponder, $jsonResponder);
        $factory = new ResponderFactory($container);
        $request = new ServerRequest('GET', '/');

        // Act
        $responder = $factory->getResponder($request);

        // Assert
        self::assertSame($htmlResponder, $responder);
    }
}

final class ResponderFactoryContainerStub implements ContainerInterface
{
    public function __construct(
        private readonly ResponderInterface $htmlResponder,
        private readonly ResponderInterface $jsonResponder,
    ) {
    }

    public function get(string $id)
    {
        return match ($id) {
            HtmlResponder::class => $this->htmlResponder,
            JsonResponder::class => $this->jsonResponder,
            default => throw new \RuntimeException('Unknown service id: ' . $id),
        };
    }

    public function has(string $id): bool
    {
        return in_array($id, [HtmlResponder::class, JsonResponder::class], true);
    }
}

final class FactoryHtmlResponderStub implements ResponderInterface
{
    public function respond(ServerRequestInterface $request, array $content, string $template): ResponseInterface
    {
        return new Response(200);
    }
}

final class FactoryJsonResponderStub implements ResponderInterface
{
    public function respond(ServerRequestInterface $request, array $content, string $template): ResponseInterface
    {
        return new Response(200);
    }
}
