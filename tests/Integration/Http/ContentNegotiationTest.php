<?php
declare(strict_types=1);

namespace Integration\Http;

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class ContentNegotiationTest extends HttpIntegrationTestCase
{
    public function testHtmlAcceptReturnsHtmlContentType(): void
    {
        // Arrange
        $headers = ['Accept' => 'text/html'];

        // Act
        $response = $this->dispatch('GET', '/contact', $headers);

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html', $response->getHeaderLine('Content-Type'));
    }

    public function testJsonAcceptReturnsJsonContentType(): void
    {
        // Arrange
        $headers = ['Accept' => 'application/json'];

        // Act
        $response = $this->dispatch('GET', '/contact', $headers);
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('Hello there ', $payload['greeting']);
    }
}
