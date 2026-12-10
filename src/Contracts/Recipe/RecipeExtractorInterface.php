<?php
declare(strict_types=1);

namespace Basic\Contracts\Recipe;

interface RecipeExtractorInterface
{
    public function extract(array $images): array;
}
