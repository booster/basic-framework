<?php
declare(strict_types=1);

namespace Unit\Recipe;

use Basic\Http\Exception\RecipeApiException;
use Basic\Infrastructure\Recipe\RecipeResultValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeResultValidator::class)]
final class RecipeResultValidatorTest extends TestCase
{
    private function validate(array $recipe): array
    {
        return (new RecipeResultValidator())->validate(
            json_encode($recipe, JSON_THROW_ON_ERROR),
            json_decode(file_get_contents(dirname(__DIR__, 3) . '/resources/api/recipe.schema.json')),
        );
    }

    private function recipe(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2) . '/Fixtures/recipe.json'), true);
    }

    public function testAllowsMissingIngredientsStepsAndFacts(): void
    {
        $recipe = $this->recipe();
        $recipe['ingredientSections'] = [];
        $recipe['steps'] = [];
        $recipe['servings'] = '';
        $recipe['cookingMinutes'] = null;
        self::assertSame($recipe, $this->validate($recipe));
    }

    #[DataProvider('invalidFields')]
    public function testRejectsInvalidContractValues(string $field, mixed $value): void
    {
        $recipe = $this->recipe();
        $recipe[$field] = $value;
        $this->expectException(RecipeApiException::class);
        $this->validate($recipe);
    }

    public static function invalidFields(): array
    {
        return [
            ['schemaVersion', 2],
            ['status', 'invented'],
            ['categories', ['Dinner']],
            ['servings', '0'],
            ['servings', '1½'],
            ['cookingMinutes', -1],
            ['cookingMinutes', 1.5],
            ['ovenTemperature', 999],
            ['warnings', array_fill(0, 31, 'warning')],
            ['summary', str_repeat('x', 10001)],
        ];
    }

    public function testRejectsReversedRangeWithoutFloatingPointRounding(): void
    {
        $recipe = $this->recipe();
        $recipe['ingredientSections'][0]['ingredients'][0]['quantity'] = '99999999999999999999999999999.99';
        $recipe['ingredientSections'][0]['ingredients'][0]['quantityUpperBound'] = '99999999999999999999999999999.98';
        $this->expectException(RecipeApiException::class);
        $this->validate($recipe);
    }

    public function testAcceptsEquivalentRangeWithLeadingAndTrailingZeros(): void
    {
        $recipe = $this->recipe();
        $recipe['ingredientSections'][0]['ingredients'][0]['quantity'] = '001.50';
        $recipe['ingredientSections'][0]['ingredients'][0]['quantityUpperBound'] = '1.500';
        self::assertSame($recipe, $this->validate($recipe));
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(RecipeApiException::class);
        (new RecipeResultValidator())->validate('not json', new \stdClass());
    }
}
