<?php

namespace Basic\Contracts\Validation;

use ReflectionParameter;

interface RequestDTOValidatorRuleInterface
{
    public function handle(ReflectionParameter $parameter, array $requestData, callable $next): void;
}
