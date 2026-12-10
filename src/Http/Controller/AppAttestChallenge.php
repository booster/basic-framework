<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Request\DTO\AppAttestChallengeDTO;
use Basic\Infrastructure\Recipe\AppAttestService;

final readonly class AppAttestChallenge implements BasicControllerInterface
{
    public function __construct(private AppAttestService $attest)
    {
    }

    public function getResponse(?AppAttestChallengeDTO $requestDTO = null): array
    {
        return $this->attest->challenge($requestDTO->keyId, $requestDTO->purpose);
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
