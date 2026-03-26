<?php
declare(strict_types=1);
namespace Basic\Http\Request\Validation;

use Basic\Contracts\Validation\RequestDTOValidatorRuleInterface;
use ReflectionParameter;

class RequestDTONullableRule implements RequestDTOValidatorRuleInterface
{

    public function handle(ReflectionParameter $parameter, array $requestData, callable $next): void
    {
        $paramName = $parameter->getName();
        $paramType = $parameter->getType();

        $hasValue = $requestData[$paramName] ?? null;

        if ($hasValue === null && $paramType?->allowsNull()) {
            return;
        }

        $next($parameter, $requestData);
    }
}
