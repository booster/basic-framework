<?php

namespace Basic\Contracts\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

interface ResponderInterface
{
    public function respond(ServerRequestInterface $request, array $content, string $template): ResponseInterface;
}
