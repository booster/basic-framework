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
    public function respond(ServerRequestInterface $request, array $content, ?string $template, int $status = 200, array $headers = []): ResponseInterface
    {
        return new Response($status, array_merge($headers, ['Content-Type' => Type::JSON->value]), json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
