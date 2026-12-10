<?php
declare(strict_types=1);

namespace Tests\Fixtures;

use AppAttest\Verifier;
use Basic\Infrastructure\Recipe\AppAttestVerifierFactory;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;

final class TestAppAttestVerifierFactory extends AppAttestVerifierFactory
{
    public function __construct(private Verifier $verifier)
    {
    }

    public function make(RecipeApiConfiguration $config): Verifier
    {
        return $this->verifier;
    }
}
