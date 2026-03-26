<?php
declare(strict_types=1);

namespace Basic\Http\Response\Responder;

use Basic\Contracts\Http\ResponderInterface;
use Basic\Http\Response\Type\Type;
use Basic\Support\Facade\View;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class HtmlResponder implements ResponderInterface
{

    public function respond(ServerRequestInterface $request, array $content, string $template): ResponseInterface
    {
        return new Response(200, ['Content-Type' => Type::HTML->value], View::render(template: $template, context: $content));
    }
}
