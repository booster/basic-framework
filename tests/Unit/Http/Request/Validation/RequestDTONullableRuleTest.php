<?php
declare(strict_types=1);

namespace Unit\Http\Request\Validation;

use Basic\Http\Request\Validation\RequestDTONullableRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(RequestDTONullableRule::class)]
final class RequestDTONullableRuleTest extends TestCase
{
    public function testSkipsNextWhenValueMissingAndParameterIsNullable(): void
    {
        // Arrange
        $rule = new RequestDTONullableRule();
        $parameter = (new ReflectionMethod(NullableRuleFixture::class, 'nullable'))->getParameters()[0];
        $called = false;

        // Act
        $rule->handle($parameter, [], static function () use (&$called): void {
            $called = true;
        });

        // Assert
        self::assertFalse($called);
    }

    public function testCallsNextWhenValueIsPresent(): void
    {
        // Arrange
        $rule = new RequestDTONullableRule();
        $parameter = (new ReflectionMethod(NullableRuleFixture::class, 'nullable'))->getParameters()[0];
        $called = false;

        // Act
        $rule->handle($parameter, ['firstname' => 'Rene'], static function () use (&$called): void {
            $called = true;
        });

        // Assert
        self::assertTrue($called);
    }
}

final class NullableRuleFixture
{
    public function nullable(?string $firstname): void
    {
    }
}
