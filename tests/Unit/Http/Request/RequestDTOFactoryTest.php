<?php
declare(strict_types=1);

namespace Unit\Http\Request;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Contracts\Request\RequestDTOInterface;
use Basic\Http\Request\RequestDTOFactory;
use Basic\Http\Request\Validation\RequestDTOValidator;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestDTOFactory::class)]
#[UsesClass(RequestDTOValidator::class)]
final class RequestDTOFactoryTest extends TestCase
{
    public function testMapsGetQueryParamsIntoDto(): void
    {
        // Arrange
        $factory = new RequestDTOFactory(new RequestDTOValidator());
        $request = (new ServerRequest('GET', '/'))->withQueryParams([
            'firstname' => 'Jane',
            'lastname' => 'Doe',
        ]);

        // Act
        $dto = $factory->map($request, new DtoControllerFixture());

        // Assert
        self::assertInstanceOf(MappingRequestDTOFixture::class, $dto);
        /** @var MappingRequestDTOFixture $dto */
        self::assertSame('Jane', $dto->getFirstname());
        self::assertSame('Doe', $dto->getLastname());
    }

    public function testMapsPostJsonBodyIntoDto(): void
    {
        // Arrange
        $factory = new RequestDTOFactory(new RequestDTOValidator());
        $request = (new ServerRequest('POST', '/signup'))
            ->withHeader('Content-Type', 'application/json')
            ->withBody(Stream::create('{"firstname":"John","lastname":"Smith"}'));

        // Act
        $dto = $factory->map($request, new DtoControllerFixture());

        // Assert
        self::assertInstanceOf(MappingRequestDTOFixture::class, $dto);
        /** @var MappingRequestDTOFixture $dto */
        self::assertSame('John', $dto->getFirstname());
        self::assertSame('Smith', $dto->getLastname());
    }

    public function testReturnsNullWhenControllerHasNoDtoParameter(): void
    {
        // Arrange
        $factory = new RequestDTOFactory(new RequestDTOValidator());
        $request = new ServerRequest('GET', '/');

        // Act
        $dto = $factory->map($request, new NoDtoControllerFixture());

        // Assert
        self::assertNull($dto);
    }
}

final class DtoControllerFixture implements BasicControllerInterface
{
    public function getResponse(?MappingRequestDTOFixture $requestDTO = null): array
    {
        return [];
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}

final class NoDtoControllerFixture implements BasicControllerInterface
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

final class MappingRequestDTOFixture implements RequestDTOInterface
{
    private function __construct(
        private readonly string $firstname,
        private readonly string $lastname,
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            firstname: $data['firstname'],
            lastname: $data['lastname'],
        );
    }

    public function getFirstname(): string
    {
        return $this->firstname;
    }

    public function getLastname(): string
    {
        return $this->lastname;
    }
}
