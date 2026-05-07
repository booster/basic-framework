<?php
declare(strict_types=1);
namespace Basic\Http\Request\DTO;

use Basic\Contracts\Request\RequestDTOInterface;

class FrontpageRequestDTO implements RequestDTOInterface
{

    private function __construct(private readonly ?string $firstname)
    {
    }

    public static function fromArray(array $data): FrontpageRequestDTO
    {
        return new self(firstname: $data['firstname'] ?? null);
    }

    public function getFirstname(): ?string
    {
        return $this->firstname ?? null;
    }
}
