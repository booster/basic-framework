<?php
declare(strict_types=1);
namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Request\DTO\NewContractRequestDTO;

class NewContact implements BasicControllerInterface
{

    public function getResponse(?NewContractRequestDTO $requestDTO = null): array
    {
        return ['status' => 200, 'message' => 'Contact created: ' . $requestDTO->getFullName()];
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
