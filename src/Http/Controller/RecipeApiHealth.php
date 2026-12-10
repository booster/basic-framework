<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;

final class RecipeApiHealth implements BasicControllerInterface
{
    public function getResponse(): array
    {
        return ['status' => 'ok', 'service' => 'recipe-extraction', 'schemaVersion' => 1];
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
