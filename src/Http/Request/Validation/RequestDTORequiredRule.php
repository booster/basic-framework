<?php

namespace Basic\Http\Request\Validation;

use Basic\Contracts\Validation\RequestDTOValidatorRuleInterface;
use InvalidArgumentException;
use ReflectionParameter;

class RequestDTORequiredRule implements RequestDTOValidatorRuleInterface
{

    public function handle(ReflectionParameter $parameter, array $requestData, callable $next): void
    {
        $paramName = $parameter->getName();
        $hasValue = $requestData[$paramName] ?? null;

        ($hasValue === null && $parameter->isOptional() === false)
            && throw new InvalidArgumentException('Missing required parameter: ' . $paramName);

        $next($parameter, $requestData);
    }
}
