<?php
declare(strict_types=1);
namespace Basic\Contracts\Http;

interface BasicControllerInterface
{
    public function getResponse(): array;

    public function getTemplate(): ?string;
}
