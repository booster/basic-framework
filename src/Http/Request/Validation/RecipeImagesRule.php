<?php
declare(strict_types=1);

namespace Basic\Http\Request\Validation;

use Basic\Contracts\Validation\RequestDTOValidatorRuleInterface;
use Basic\Http\Exception\RecipeApiException;
use Basic\Http\Request\DTO\RecipeExtractionRequestDTO;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;
use Basic\Infrastructure\Recipe\RecipeImage;
use Psr\Http\Message\UploadedFileInterface;
use ReflectionParameter;

final class RecipeImagesRule implements RequestDTOValidatorRuleInterface
{
    public function handle(ReflectionParameter $parameter, array $requestData, callable $next): void
    {
        if ($parameter->getDeclaringClass()?->getName() !== RecipeExtractionRequestDTO::class) {
            $next($parameter, $requestData);
            return;
        }
        if (array_keys($requestData) !== ['images']) {
            throw new RecipeApiException(400, 'invalid_request', 'Only the images[] multipart field is accepted.');
        }
        $files = $requestData['images'];
        if (!is_array($files) || !array_is_list($files) || count($files) < 1 || count($files) > 5) {
            throw new RecipeApiException(422, 'invalid_images', 'Upload between one and five images using images[].');
        }
        $total = 0;
        foreach ($files as $file) {
            if (!$file instanceof UploadedFileInterface) {
                throw new RecipeApiException(422, 'invalid_images', 'Every image must be an uploaded file.');
            }
            $total += strlen(RecipeImage::read($file));
            if ($total > RecipeApiConfiguration::MAX_TOTAL_IMAGE_BYTES) {
                throw new RecipeApiException(413, 'images_too_large', 'Combined image data must be at most 16 MiB.');
            }
        }
        $next($parameter, $requestData);
    }
}
