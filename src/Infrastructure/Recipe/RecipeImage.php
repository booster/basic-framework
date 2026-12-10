<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;
use Psr\Http\Message\UploadedFileInterface;

final class RecipeImage
{
    public static function read(UploadedFileInterface $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            $large = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new RecipeApiException($large ? 413 : 422, 'invalid_image', 'An image upload failed.');
        }
        if (($file->getSize() ?? 0) > RecipeApiConfiguration::MAX_IMAGE_BYTES) {
            throw new RecipeApiException(413, 'image_too_large', 'Each image must be at most 6 MiB.');
        }
        $stream = $file->getStream();
        $stream->rewind();
        $data = $stream->read(RecipeApiConfiguration::MAX_IMAGE_BYTES + 1);
        $stream->rewind();
        if (strlen($data) > RecipeApiConfiguration::MAX_IMAGE_BYTES) {
            throw new RecipeApiException(413, 'image_too_large', 'Each image must be at most 6 MiB.');
        }
        $info = @getimagesizefromstring($data);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > RecipeApiConfiguration::MAX_PIXELS) {
            throw new RecipeApiException(422, 'invalid_image', 'Use valid JPEG, PNG or WebP images, at most 12 megapixels each.');
        }
        return $data;
    }

    /** Re-encode in memory: filenames, EXIF and other metadata never go upstream. */
    public static function dataUrl(UploadedFileInterface $file): string
    {
        $source = @imagecreatefromstring(self::read($file));
        if ($source === false) {
            throw new RecipeApiException(422, 'invalid_image', 'An image could not be decoded.');
        }
        $ratio = min(1.0, 2048 / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $ratio));
        $height = max(1, (int) round(imagesy($source) * $ratio));
        $target = imagecreatetruecolor($width, $height);
        $stream = fopen('php://temp/maxmemory:8388608', 'w+b');
        try {
            imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
            imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
            if ($stream === false || !imagejpeg($target, $stream, 85)) {
                throw new RecipeApiException(503, 'image_processing_failed', 'Image processing is unavailable.');
            }
            rewind($stream);
            return 'data:image/jpeg;base64,' . base64_encode(stream_get_contents($stream));
        } finally {
            imagedestroy($source);
            imagedestroy($target);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
