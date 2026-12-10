<?php
declare(strict_types=1);

namespace Basic\Http\Request\DTO;

use Basic\Contracts\Request\RequestDTOInterface;

final readonly class AppAttestChallengeDTO implements RequestDTOInterface
{
    private function __construct(public string $keyId, public string $purpose)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self($data['keyId'], $data['purpose']);
    }
}
