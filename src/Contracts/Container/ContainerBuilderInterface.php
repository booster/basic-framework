<?php

namespace Basic\Contracts\Container;

use Psr\Container\ContainerInterface;

interface ContainerBuilderInterface
{
    public function addDefinitions(array $definitions): void;
    public function build(): ContainerInterface;
}
