<?php
declare(strict_types=1);

namespace Basic\Http\Exception;

use RuntimeException;

final class RecipeApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
