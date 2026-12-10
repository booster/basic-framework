<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;
use Opis\JsonSchema\Validator;
use stdClass;

final class RecipeResultValidator
{
    public function validate(string $json, stdClass $schema): array
    {
        $data = json_decode($json);
        if (!$data instanceof stdClass || !(new Validator())->validate($data, $schema)->isValid()) {
            throw new RecipeApiException(502, 'invalid_upstream_response', 'The extracted recipe failed validation.');
        }
        $recipe = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $ingredientCount = 0;
        foreach ($recipe['ingredientSections'] as $section) {
            $ingredientCount += count($section['ingredients']);
            foreach ($section['ingredients'] as $ingredient) {
                if ($ingredient['quantity'] !== '' && $ingredient['quantityUpperBound'] !== ''
                    && $this->compareDecimals($ingredient['quantityUpperBound'], $ingredient['quantity']) < 0) {
                    throw new RecipeApiException(502, 'invalid_upstream_response', 'The extracted recipe contains an invalid quantity range.');
                }
            }
        }
        if ($ingredientCount > 300 || ($recipe['servings'] !== '' && (float) $recipe['servings'] <= 0)) {
            throw new RecipeApiException(502, 'invalid_upstream_response', 'The extracted recipe failed validation.');
        }
        $error = match ($recipe['status']) {
            'unreadable' => ['image_unreadable', 'The photos could not be read reliably.'],
            'multiple_recipes' => ['multiple_recipes', 'Choose photos belonging to one recipe.'],
            'not_recipe' => ['not_recipe', 'No recipe was found in the photos.'],
            default => null,
        };
        if ($error !== null) {
            throw new RecipeApiException(422, $error[0], $error[1]);
        }
        return $recipe;
    }

    private function compareDecimals(string $left, string $right): int
    {
        [$li, $lf] = array_pad(explode('.', $left, 2), 2, '');
        [$ri, $rf] = array_pad(explode('.', $right, 2), 2, '');
        $li = ltrim($li, '0') ?: '0';
        $ri = ltrim($ri, '0') ?: '0';
        $scale = max(strlen($lf), strlen($rf));
        return (strlen($li) <=> strlen($ri))
            ?: strcmp($li, $ri)
            ?: strcmp(str_pad($lf, $scale, '0'), str_pad($rf, $scale, '0'));
    }
}
