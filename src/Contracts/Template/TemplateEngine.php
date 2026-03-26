<?php

namespace Basic\Contracts\Template;

interface TemplateEngine
{
    public function render(string $template, array $context = []): string;
}
