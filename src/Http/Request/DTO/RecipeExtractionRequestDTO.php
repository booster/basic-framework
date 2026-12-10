<?php
declare(strict_types=1);

namespace Basic\Http\Request\DTO;

use Basic\Contracts\Request\RequestDTOInterface;

final readonly class RecipeExtractionRequestDTO implements RequestDTOInterface
{
    private function __construct(private array $images)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self(images: $data['images']);
    }

    public function getImages(): array
    {
        return $this->images;
    }
}
