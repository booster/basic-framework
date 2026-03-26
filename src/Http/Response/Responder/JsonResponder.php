<?php
declare(strict_types=1);
namespace Basic\Http\Response\Responder;

use Basic\Contracts\Http\ResponderInterface;
use Basic\Http\Response\Type\Type;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class JsonResponder implements ResponderInterface
{
    public function respond(ServerRequestInterface $request, array $content, ?string $template): ResponseInterface
    {
        return new Response(200, ['Content-Type' => Type::JSON->value], json_encode($content));
    }
}
