<?php
declare(strict_types=1);

namespace Unit\Http\Request\Validation;

use Basic\Http\Request\Validation\RequestDTOTypeRule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(RequestDTOTypeRule::class)]
final class RequestDTOTypeRuleTest extends TestCase
{
    public function testThrowsWhenProvidedValueHasWrongType(): void
    {
        // Arrange
        $rule = new RequestDTOTypeRule();
        $parameter = (new ReflectionMethod(TypeRuleFixture::class, 'typed'))->getParameters()[0];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Parameter firstname is wrong type, was expecting string but got int');

        // Act
        $rule->handle($parameter, ['firstname' => 123], static function (): void {
        });

        // Assert
        // Exception assertion is handled by PHPUnit.
    }

    public function testCallsNextWhenProvidedValueMatchesType(): void
    {
        // Arrange
        $rule = new RequestDTOTypeRule();
        $parameter = (new ReflectionMethod(TypeRuleFixture::class, 'typed'))->getParameters()[0];
        $called = false;

        // Act
        $rule->handle($parameter, ['firstname' => 'Rene'], static function () use (&$called): void {
            $called = true;
        });

        // Assert
        self::assertTrue($called);
    }
}

final class TypeRuleFixture
{
    public function typed(string $firstname): void
    {
    }
}
