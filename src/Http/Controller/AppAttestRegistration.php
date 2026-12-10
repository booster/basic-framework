<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Request\DTO\AppAttestRegistrationDTO;
use Basic\Infrastructure\Recipe\AppAttestService;

final readonly class AppAttestRegistration implements BasicControllerInterface
{
    public function __construct(private AppAttestService $attest)
    {
    }

    public function getResponse(?AppAttestRegistrationDTO $requestDTO = null): array
    {
        return $this->attest->register($requestDTO->keyId, $requestDTO->challengeId, $requestDTO->attestation);
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
