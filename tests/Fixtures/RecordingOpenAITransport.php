<?php
declare(strict_types=1);

namespace Tests\Fixtures;

use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Http\Exception\RecipeApiException;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;

final class RecordingOpenAITransport implements OpenAITransportInterface
{
    public int $calls = 0;
    public array $payload = [];
    public array $response = [];
    public ?RecipeApiException $failure = null;

    public function post(array $payload, RecipeApiConfiguration $config): array
    {
        $this->calls++;
        $this->payload = $payload;
        if ($this->failure !== null) {
            throw $this->failure;
        }
        return $this->response;
    }
}
