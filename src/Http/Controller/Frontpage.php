<?php
declare(strict_types=1);
namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Request\DTO\FrontpageRequestDTO;

readonly class Frontpage implements BasicControllerInterface
{
    public function __construct(private string $template = 'frontpage.latte')
    {
    }

    public function getResponse(?FrontpageRequestDTO $frontpageRequestDTO = null): array
    {
       return ['greeting' => 'Welcome on the frontpage... :) '. $frontpageRequestDTO->getFirstname()];
    }

    public function getTemplate(): string
    {
        return $this->template;
    }
}
