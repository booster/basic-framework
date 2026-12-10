<?php
declare(strict_types=1);

namespace Basic\Http\Request\Validation;

use Basic\Contracts\Request\RequestDTOInterface;
use Basic\Contracts\Validation\RequestDTOValidatorRuleInterface;
use ReflectionClass;
use ReflectionParameter;

class RequestDTOValidator
{
    /**
     * @var array<int, RequestDTOValidatorRuleInterface>
     */
    private array $rules;
    public function __construct(RequestDTOValidatorRuleInterface ...$rules)
    {
        $this->rules = $rules;
    }

    public function validate(string $requestDTO, array $requestData): RequestDTOInterface
    {
        $reflectionClass = new ReflectionClass($requestDTO);

        foreach ($reflectionClass->getConstructor()?->getParameters() ?? [] as $parameter) {
            $this->runValidationChain($parameter, $requestData);
        }

        $uninitializedRequestDTO = $reflectionClass->newInstanceWithoutConstructor();

        return $uninitializedRequestDTO::fromArray($requestData);
    }

    private function runValidationChain(ReflectionParameter $parameter, array $requestData, int $index = 0): void
    {
        if (!isset($this->rules[$index])) {
            return;
        }

        $this->rules[$index]->handle($parameter, $requestData, function (ReflectionParameter $parameter, array $requestData) use ($index): void {
            $this->runValidationChain($parameter, $requestData, $index + 1);
        });
    }
}
