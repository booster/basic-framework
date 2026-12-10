<?php
declare(strict_types=1);

namespace Tests\Fixtures;

use AppAttest\Verifier;
use Basic\Bootstrap\BootstrapApp;
use Basic\Contracts\Container\ContainerBuilderInterface;
use Basic\Infrastructure\Recipe\AppAttestVerifierFactory;

final class AttestedTestApp extends BootstrapApp
{
    public function __construct(private Verifier $verifier)
    {
        parent::__construct();
    }

    public function getBuilderAdapter(): ContainerBuilderInterface
    {
        $builder = parent::getBuilderAdapter();
        $builder->addDefinitions([
            AppAttestVerifierFactory::class => new TestAppAttestVerifierFactory($this->verifier),
        ]);
        return $builder;
    }
}
