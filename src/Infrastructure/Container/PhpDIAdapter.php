<?php

namespace Basic\Infrastructure\Container;

use Basic\Contracts\Container\ContainerBuilderInterface;
use DI\ContainerBuilder;
use Psr\Container\ContainerInterface;

class PhpDIAdapter implements ContainerBuilderInterface
{
    private ContainerBuilder $builder;

    public function __construct() {
        $this->builder = new ContainerBuilder();
    }
    public function addDefinitions(array $definitions): void
    {
        $this->builder->addDefinitions($definitions);
    }

    public function build(): ContainerInterface
    {
        return $this->builder->build();
    }
}
