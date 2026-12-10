<?php
declare(strict_types=1);

namespace Integration\Http;

use PHPUnit\Framework\Attributes\CoversNothing;
use InvalidArgumentException;

#[CoversNothing]
final class PostContactTest extends HttpIntegrationTestCase
{
    public function testPostContactWithJsonPayloadReturnsSuccess(): void
    {
        // Arrange
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        $body = '{"firstname":"Jane","lastname":"Doe"}';

        // Act
        $response = $this->dispatch(
            method: 'POST',
            uri: '/contact',
            headers: $headers,
            body: $body,
        );
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(200, $payload['status']);
        self::assertSame('Contact created: Jane Doe', $payload['message']);
    }

    public function testPostContactWithInvalidPayloadThrowsValidationException(): void
    {
        // Arrange
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        $body = '{"firstname":"Jane","lastname":null}';
        $this->expectException(InvalidArgumentException::class);

        // Act
        $this->dispatch(
            method: 'POST',
            uri: '/contact',
            headers: $headers,
            body: $body,
        );

        // Assert
        // Exception assertion is handled by PHPUnit.
    }
}
