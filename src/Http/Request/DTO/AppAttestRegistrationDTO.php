<?php
declare(strict_types=1);

namespace Basic\Http\Request\DTO;

use Basic\Contracts\Request\RequestDTOInterface;

final readonly class AppAttestRegistrationDTO implements RequestDTOInterface
{
    private function __construct(public string $keyId, public string $challengeId, public string $attestation)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self($data['keyId'], $data['challengeId'], $data['attestation']);
    }
}
