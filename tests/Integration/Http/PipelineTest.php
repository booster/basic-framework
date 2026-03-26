<?php
declare(strict_types=1);

namespace Integration\Http;

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class PipelineTest extends HttpIntegrationTestCase
{
    public function testGetFrontpageReturns200(): void
    {
        // Arrange
        $headers = ['Accept' => 'text/html'];
        $queryParams = ['firstname' => 'Jane'];

        // Act
        $response = $this->dispatch(
            method: 'GET',
            uri: '/',
            headers: $headers,
            queryParams: $queryParams,
        );

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Welcome on the frontpage', (string) $response->getBody());
    }

    public function testGetContactReturns200(): void
    {
        // Arrange
        $headers = ['Accept' => 'text/html'];

        // Act
        $response = $this->dispatch('GET', '/contact', $headers);

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Kontakt siden er her', (string) $response->getBody());
    }

    public function testUnknownRouteReturns404(): void
    {
        // Arrange
        $uri = '/does-not-exist';

        // Act
        $response = $this->dispatch('GET', $uri);

        // Assert
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Not Found', (string) $response->getBody());
    }
}
