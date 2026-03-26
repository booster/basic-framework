<?php

namespace Basic\Contracts\Request;

use Psr\Http\Message\ServerRequestInterface;
use Basic\Contracts\Http\BasicControllerInterface;

interface RequestDTOFactoryInterface
{
    public function map(ServerRequestInterface $server_request, BasicControllerInterface $controller): ?RequestDTOInterface;
}
