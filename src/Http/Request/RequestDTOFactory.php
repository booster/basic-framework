<?php
declare(strict_types = 1);
namespace Basic\Http\Request;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Contracts\Request\RequestDTOFactoryInterface;
use Basic\Contracts\Request\RequestDTOInterface;
use Basic\Http\Request\Validation\RequestDTOValidator;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionMethod;
use stdClass;

class RequestDTOFactory implements RequestDTOFactoryInterface
{
    public function __construct(private RequestDTOValidator $request_dto_validator)
    {
    }

    public function map(ServerRequestInterface $server_request, BasicControllerInterface $controller): ?RequestDTOInterface
    {
        $requestDTO = $this->getRequestDTOClass(controller: $controller);

        return $requestDTO ? $this->createRequestDTO(server_request: $server_request, requestDTO: $requestDTO) : null;
    }

    private function unpackRequestParams(ServerRequestInterface $server_request): array
    {
        $method = $server_request->getMethod();

        return match ($method) {
            'GET' => $server_request->getQueryParams(),
            'POST' => $this->getPostBody(server_request: $server_request),
        };
    }

    private function getRequestDTOClass(BasicControllerInterface $controller): ?string
    {
        $reflection = new ReflectionMethod($controller, 'getResponse');
        $params = $reflection->getParameters();
        $requestDTO = !empty($params) ? $params[0]->getType()?->getName() : null;

        return $requestDTO ?? class_exists($requestDTO ?? '') ? $requestDTO : null;
    }

    /**
     * Handle multiple post types here...
     *
     * @param ServerRequestInterface $server_request
     * @return array
     */
    private function getPostBody(ServerRequestInterface $server_request): array
    {
        $content_type = $server_request->getHeaderLine('Content-Type');

        $type = strtolower(trim(explode(';', $content_type)[0]));
        if ($type === 'multipart/form-data') {
            $body = $server_request->getParsedBody() ?? [];
            if (!is_array($body)) {
                throw new InvalidArgumentException('Expected multipart form fields.');
            }
            return array_replace($body, $server_request->getUploadedFiles());
        }
        if ($type === 'application/json') {
            try {
                $decoded = json_decode((string) $server_request->getBody(), flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('Expected a valid JSON object.', previous: $exception);
            }
            if (!$decoded instanceof stdClass) {
                throw new InvalidArgumentException('Expected a JSON object.');
            }
            return json_decode((string) $server_request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        }
        $body = $server_request->getParsedBody();
        if (is_array($body)) {
            return $body;
        }
        if ($type === 'application/x-www-form-urlencoded') {
            parse_str((string) $server_request->getBody(), $fields);
            return $fields;
        }
        throw new InvalidArgumentException('Unsupported request body type.');
    }

    private function createRequestDTO(ServerRequestInterface $server_request, string $requestDTO): RequestDTOInterface
    {
        return $this->request_dto_validator->validate(
            requestDTO: $requestDTO,
            requestData: $this->unpackRequestParams(server_request: $server_request)
        );
    }
}
