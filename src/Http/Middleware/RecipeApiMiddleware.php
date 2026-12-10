<?php
declare(strict_types=1);

namespace Basic\Http\Middleware;

use Basic\Http\Exception\RecipeApiException;
use Basic\Http\Response\Responder\JsonResponder;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;
use Basic\Infrastructure\Recipe\RecipeApiConfigurationLoader;
use Basic\Infrastructure\Recipe\RecipeQuota;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final readonly class RecipeApiMiddleware implements MiddlewareInterface
{
    public function __construct(
        private RecipeApiConfigurationLoader $configuration,
        private RecipeQuota $quota,
        private JsonResponder $responder,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (!str_starts_with($path, '/api/v1/')) {
            return $handler->handle($request);
        }
        $requestId = bin2hex(random_bytes(16));
        $request = $request->withHeader('Accept', 'application/json');
        try {
            if ($path === '/api/v1/health' && $request->getMethod() === 'GET') {
                return $this->headers($handler->handle($request), $requestId);
            }
            if ($path !== '/api/v1/recipe-extractions') {
                throw new RecipeApiException(404, 'not_found', 'API route not found.');
            }
            if ($request->getMethod() !== 'POST') {
                throw new RecipeApiException(405, 'method_not_allowed', 'Use POST for recipe extraction.');
            }
            $config = $this->configuration->load();
            if (!$config->local && $request->getUri()->getScheme() !== 'https') {
                throw new RecipeApiException(400, 'https_required', 'Use HTTPS for this endpoint.');
            }
            $client = $this->authenticate($request, $config);
            $length = $request->getHeaderLine('Content-Length');
            if ($length !== '' && (!ctype_digit($length) || (int) $length > RecipeApiConfiguration::MAX_REQUEST_BYTES)) {
                throw new RecipeApiException(413, 'request_too_large', 'The upload exceeds the request limit.');
            }
            $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
            if ($type !== 'multipart/form-data') {
                throw new RecipeApiException(415, 'unsupported_media_type', 'Use multipart/form-data with images[] files.');
            }
            $response = $this->quota->run($config, $client, static fn() => $handler->handle($request));
            return $this->headers($response, $requestId);
        } catch (RecipeApiException $exception) {
            return $this->error($request, $requestId, $exception);
        } catch (InvalidArgumentException) {
            return $this->error($request, $requestId, new RecipeApiException(400, 'invalid_request', 'Missing or invalid request fields.'));
        } catch (Throwable) {
            // Never disclose exception details: they can contain credentials or image data.
            return $this->error($request, $requestId, new RecipeApiException(500, 'internal_error', 'The extraction could not be completed.'));
        }
    }

    private function authenticate(ServerRequestInterface $request, RecipeApiConfiguration $config): string
    {
        $authorization = $request->getHeaderLine('Authorization');
        if (strlen($authorization) <= 520 && preg_match('/^Bearer ([A-Za-z0-9_-]{32,512})$/D', $authorization, $matches)) {
            $hash = hash('sha256', $matches[1]);
            foreach ($config->clients as $client => $expected) {
                if (hash_equals($expected, $hash)) {
                    return $client;
                }
            }
        }
        throw new RecipeApiException(401, 'unauthorized', 'A valid owner access token is required.');
    }

    private function headers(ResponseInterface $response, string $requestId): ResponseInterface
    {
        return $response->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Request-ID', $requestId);
    }

    private function error(ServerRequestInterface $request, string $id, RecipeApiException $exception): ResponseInterface
    {
        $headers = [];
        if ($exception->retryAfter !== null) {
            $headers['Retry-After'] = (string) $exception->retryAfter;
        }
        if ($exception->status === 401) {
            $headers['WWW-Authenticate'] = 'Bearer realm="recipe-api"';
        }
        if ($exception->status === 405) {
            $headers['Allow'] = 'POST';
        }
        return $this->headers($this->responder->respond($request, [
            'error' => ['code' => $exception->errorCode, 'message' => $exception->getMessage()],
            'requestId' => $id,
        ], null, $exception->status, $headers), $id);
    }
}
