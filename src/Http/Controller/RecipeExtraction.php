<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Contracts\Recipe\RecipeExtractorInterface;
use Basic\Http\Request\DTO\RecipeExtractionRequestDTO;

final readonly class RecipeExtraction implements BasicControllerInterface
{
    public function __construct(private RecipeExtractorInterface $extractor)
    {
    }

    public function getResponse(?RecipeExtractionRequestDTO $requestDTO = null): array
    {
        return $this->extractor->extract($requestDTO->getImages());
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
