<?php
declare(strict_types=1);

namespace Unit\Http\Request\Validation;

use Basic\Http\Request\Validation\RequestDTORequiredRule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(RequestDTORequiredRule::class)]
final class RequestDTORequiredRuleTest extends TestCase
{
    public function testThrowsForMissingRequiredParameter(): void
    {
        // Arrange
        $rule = new RequestDTORequiredRule();
        $parameter = (new ReflectionMethod(RequiredRuleFixture::class, 'required'))->getParameters()[0];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required parameter: firstname');

        // Act
        $rule->handle($parameter, [], static function (): void {
        });

        // Assert
        // Exception assertion is handled by PHPUnit.
    }

    public function testCallsNextForPresentRequiredParameter(): void
    {
        // Arrange
        $rule = new RequestDTORequiredRule();
        $parameter = (new ReflectionMethod(RequiredRuleFixture::class, 'required'))->getParameters()[0];
        $called = false;

        // Act
        $rule->handle($parameter, ['firstname' => 'Rene'], static function () use (&$called): void {
            $called = true;
        });

        // Assert
        self::assertTrue($called);
    }
}

final class RequiredRuleFixture
{
    public function required(string $firstname): void
    {
    }
}
