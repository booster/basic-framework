<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Contracts\Recipe\RecipeExtractorInterface;
use Basic\Http\Exception\RecipeApiException;
use stdClass;

final readonly class OpenAIRecipeExtractor implements RecipeExtractorInterface
{
    public function __construct(
        private RecipeApiConfigurationLoader $configuration,
        private OpenAITransportInterface $transport,
        private RecipeResultValidator $validator,
    ) {
    }

    public function extract(array $images): array
    {
        $config = $this->configuration->load();
        $resourceDirectory = dirname(__DIR__, 3) . '/resources/api';
        $schema = json_decode(file_get_contents($resourceDirectory . '/recipe.schema.json'), flags: JSON_THROW_ON_ERROR);
        $instructions = file_get_contents($resourceDirectory . '/recipe-instructions.txt');
        $content = [['type' => 'input_text', 'text' => 'Read these photos as pages of one recipe, in their given order.']];
        foreach ($images as $image) {
            $content[] = ['type' => 'input_image', 'image_url' => RecipeImage::dataUrl($image), 'detail' => 'high'];
        }
        $response = $this->transport->post([
            'model' => $config->model,
            'store' => false,
            'max_output_tokens' => 12000,
            'instructions' => $instructions,
            'tools' => [],
            'input' => [['role' => 'user', 'content' => $content]],
            // Keep the proven iOS provider schema shape; enforce size/range limits locally.
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'recipe_extraction', 'strict' => true, 'schema' => $this->providerSchema($schema)]],
        ], $config);
        if (($response['status'] ?? '') !== 'completed' || ($response['error'] ?? null) !== null || !is_array($response['output'] ?? null)) {
            throw new RecipeApiException(502, 'incomplete_extraction', 'The AI service did not return a complete recipe.');
        }
        $texts = [];
        foreach ($response['output'] as $item) {
            if (!is_array($item) || ($item['type'] ?? '') !== 'message') {
                continue;
            }
            if (!is_array($item['content'] ?? null)) {
                throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
            }
            foreach ($item['content'] ?? [] as $part) {
                if (!is_array($part)) {
                    throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
                }
                if (($part['type'] ?? '') === 'refusal') {
                    throw new RecipeApiException(422, 'extraction_refused', 'The AI service could not extract this recipe.');
                }
                if (($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) {
                    $texts[] = $part['text'];
                }
            }
        }
        if (count($texts) !== 1) {
            throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
        }
        return $this->validator->validate($texts[0], $schema);
    }

    private function providerSchema(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->providerSchema(...), $value);
        }
        if (!is_object($value)) {
            return $value;
        }
        $result = new stdClass();
        foreach (get_object_vars($value) as $key => $child) {
            if (!in_array($key, ['minimum', 'maximum', 'maxLength', 'maxItems', 'pattern'], true)) {
                $result->{$key} = $this->providerSchema($child);
            }
        }
        return $result;
    }
}
