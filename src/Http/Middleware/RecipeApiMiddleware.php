<?php
declare(strict_types=1);

namespace Basic\Http\Middleware;

use Basic\Http\Exception\RecipeApiException;
use Basic\Http\Response\Responder\JsonResponder;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;
use Basic\Infrastructure\Recipe\RecipeApiConfigurationLoader;
use Basic\Infrastructure\Recipe\RecipeQuota;
use Basic\Infrastructure\Recipe\AppAttestService;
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
        private AppAttestService $attest,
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
            $isAuth = in_array($path, ['/api/v1/app-attest/challenges', '/api/v1/app-attest/registrations'], true);
            if ($path !== '/api/v1/recipe-extractions' && !$isAuth) {
                throw new RecipeApiException(404, 'not_found', 'API route not found.');
            }
            if ($request->getMethod() !== 'POST') {
                throw new RecipeApiException(405, 'method_not_allowed', 'Use POST for recipe extraction.');
            }
            $config = $this->configuration->load();
            if (!$config->local && $request->getUri()->getScheme() !== 'https') {
                throw new RecipeApiException(400, 'https_required', 'Use HTTPS for this endpoint.');
            }
            $length = $request->getHeaderLine('Content-Length');
            $maximum = $isAuth ? 65536 : RecipeApiConfiguration::MAX_REQUEST_BYTES;
            if ($length !== '' && (!ctype_digit($length) || (int) $length > $maximum)) {
                throw new RecipeApiException(413, 'request_too_large', 'The upload exceeds the request limit.');
            }
            $this->attest->limitAnonymous($config, (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown'));
            $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
            if ($isAuth) {
                if ($type !== 'application/json') {
                    throw new RecipeApiException(415, 'unsupported_media_type', 'Use application/json.');
                }
                // Bound bytes actually read, even when Content-Length is absent or dishonest.
                $stream = $request->getBody();
                $stream->rewind();
                if (strlen($stream->read(65537)) > 65536) {
                    throw new RecipeApiException(413, 'request_too_large', 'The verification request is too large.');
                }
                $stream->rewind();
                return $this->headers($handler->handle($request), $requestId);
            }
            if ($type !== 'multipart/form-data') {
                throw new RecipeApiException(415, 'unsupported_media_type', 'Use multipart/form-data with images[] files.');
            }
            $client = $this->attest->authenticate($request, $config);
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
            $headers['WWW-Authenticate'] = 'AppAttest realm="recipe-api"';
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
