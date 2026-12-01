<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class DocController
{
    private string $docDir;

    private const MIMES = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'html' => 'text/html',
        'ico' => 'image/x-icon',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'svg' => 'image/svg+xml',
        'json' => 'application/json',
        'http' => 'text/plain',
    ];

    public function __construct()
    {
        $this->docDir = rtrim(dirname(__DIR__, 2) . '/doc', '/\\');
    }

    /**
     * GET /doc - Redireciona para /doc/
     */
    public function redirectToIndex(Request $request, Response $response): Response
    {
        return $response->withHeader('Location', '/doc/')->withStatus(302);
    }

    /**
     * GET /doc/ - Serve index.html da documentação.
     */
    public function index(Request $request, Response $response): Response
    {
        $file = $this->docDir . '/index.html';
        if (!is_file($file)) {
            $response->getBody()->write(json_encode(['error' => 'Documentação não encontrada']));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }
        $response->getBody()->write((string) file_get_contents($file));
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * GET /doc/{path} - Serve ficheiros estáticos ou páginas HTML da documentação.
     * Se path não for um ficheiro existente e não tiver extensão de asset, tenta path.html.
     */
    public function asset(Request $request, Response $response, array $args): Response
    {
        $path = $args['path'];
        $file = $this->docDir . '/' . $path;

        if (!is_file($file)) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $isAsset = isset(self::MIMES[$ext]);
            if (!$isAsset) {
                $htmlFile = $this->docDir . '/' . $path . '.html';
                if (is_file($htmlFile)) {
                    $file = $htmlFile;
                }
            }
        }

        if (!is_file($file)) {
            $response->getBody()->write(json_encode(['error' => 'Ficheiro não encontrado']));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }

        $realDoc = realpath($this->docDir);
        $realFile = realpath($file);
        if ($realDoc === false || $realFile === false || strpos($realFile, $realDoc . DIRECTORY_SEPARATOR) !== 0) {
            $response->getBody()->write(json_encode(['error' => 'Acesso negado']));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $contentType = self::MIMES[$ext] ?? 'application/octet-stream';
        $response->getBody()->write((string) file_get_contents($file));
        return $response->withHeader('Content-Type', $contentType);
    }
}
