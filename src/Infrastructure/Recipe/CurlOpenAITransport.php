<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Http\Exception\RecipeApiException;
use JsonException;

final class CurlOpenAITransport implements OpenAITransportInterface
{
    public function post(array $payload, RecipeApiConfiguration $config): array
    {
        $handle = curl_init($config->openAIBaseUrl . '/responses');
        $body = '';
        $tooLarge = false;
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $config->apiKey, 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => min(5, $config->timeoutSeconds),
            CURLOPT_TIMEOUT => $config->timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => $config->local ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > 2_000_000) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        try {
            $ok = curl_exec($handle);
            $error = curl_errno($handle);
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($tooLarge) {
                throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
            }
            if ($ok === false) {
                throw new RecipeApiException(
                    $error === CURLE_OPERATION_TIMEDOUT ? 504 : 503,
                    $error === CURLE_OPERATION_TIMEDOUT ? 'upstream_timeout' : 'upstream_unavailable',
                    'The AI service could not complete the request.',
                );
            }
            if ($status === 429 || $status >= 500) {
                throw new RecipeApiException(503, 'upstream_unavailable', 'The AI service is temporarily unavailable.', 30);
            }
            if ($status !== 200) {
                throw new RecipeApiException(502, 'upstream_rejected', 'The AI service rejected the extraction request.');
            }
            try {
                $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
            }
            if (!is_array($decoded)) {
                throw new RecipeApiException(502, 'invalid_upstream_response', 'The AI service returned an invalid response.');
            }
            return $decoded;
        } finally {
            curl_close($handle);
        }
    }
}
