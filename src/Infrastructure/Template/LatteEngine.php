<?php

namespace Basic\Infrastructure\Template;

use Basic\Contracts\Template\TemplateEngine;
use Latte\Engine;
use RuntimeException;

class LatteEngine implements TemplateEngine
{

    public function __construct(
        private readonly string $projectRoot,
        private readonly string $cacheDir,
        private readonly string $templateDir,
    )
    {
    }

    public function render(string $template, array $context = []): string
    {
        $latte = new Engine();
        $templateCacheDirectory = $this->projectRoot . $this->cacheDir;

        is_dir($templateCacheDirectory) || mkdir($templateCacheDirectory, 0777, true) || is_dir($templateCacheDirectory) || throw new RuntimeException('Cant create cache directory, directory is not writable');

        $latte->setTempDirectory($templateCacheDirectory);

        $template = ltrim($template, '/');

        return $latte->renderToString($this->projectRoot . $this->templateDir . $template, $context);
    }
}
