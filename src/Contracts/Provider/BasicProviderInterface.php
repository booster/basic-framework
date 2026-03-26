<?php

namespace Basic\Contracts\Provider;

use Basic\Contracts\Container\ContainerBuilderInterface;

interface BasicProviderInterface
{
    public function register(ContainerBuilderInterface $builder): void;
}
