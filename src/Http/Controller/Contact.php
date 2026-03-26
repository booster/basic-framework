<?php
declare(strict_types=1);
namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;

class Contact implements BasicControllerInterface
{
    public function __construct(public string $template = 'contact.latte')
    {
    }

    public function getResponse(): array
    {
        return ['greeting' => 'Hello there '];
    }

    public function getTemplate(): ?string
    {
        return $this->template;
    }
}
