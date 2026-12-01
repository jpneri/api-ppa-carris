<?php

declare(strict_types=1);

namespace PpaCarris\Api\View;

class View
{
    private string $basePath;

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * Renderiza um template PHP com os dados passados e devolve o HTML.
     *
     * @param string $name Nome do ficheiro (ex: 'verify-invalid') sem extensão
     * @param array<string, mixed> $data Variáveis disponíveis no template
     */
    public function render(string $name, array $data = []): string
    {
        $file = $this->basePath . '/' . $name . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View não encontrada: ' . $name);
        }
        ob_start();
        extract($data, EXTR_SKIP);
        require $file;
        return (string) ob_get_clean();
    }
}
