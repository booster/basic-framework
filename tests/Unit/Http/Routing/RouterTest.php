<?php
declare(strict_types=1);

namespace Unit\Http\Routing;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Routing\RouteModel;
use Basic\Http\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Router::class)]
#[UsesClass(RouteModel::class)]
final class RouterTest extends TestCase
{
    public function testResolvesRegisteredGetRoute(): void
    {
        // Arrange
        $router = new Router();
        $controller = new RoutingTestController();
        $router->get('/hello', fn() => $controller);

        // Act
        $routeModel = $router->resolveRoute('GET', '/hello');

        // Assert
        self::assertInstanceOf(RouteModel::class, $routeModel);
        self::assertSame('GET', $routeModel->getMethod());
        self::assertSame('/hello', $routeModel->getPath());
        self::assertSame($controller, $routeModel->getController());
    }

    public function testResolvesRegisteredPostRoute(): void
    {
        // Arrange
        $router = new Router();
        $router->post('/contact', fn() => new RoutingTestController());

        // Act
        $routeModel = $router->resolveRoute('POST', '/contact');

        // Assert
        self::assertInstanceOf(RouteModel::class, $routeModel);
        self::assertSame('POST', $routeModel->getMethod());
        self::assertSame('/contact', $routeModel->getPath());
    }

    public function testReturnsNullForUnknownRoute(): void
    {
        // Arrange
        $router = new Router();
        $router->get('/exists', fn() => new RoutingTestController());

        // Act
        $routeModel = $router->resolveRoute('GET', '/missing');

        // Assert
        self::assertNull($routeModel);
    }
}

final class RoutingTestController implements BasicControllerInterface
{
    public function getResponse(): array
    {
        return [];
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
