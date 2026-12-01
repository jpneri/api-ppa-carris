<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Import\ImportService;
use PpaCarris\Api\View\View;

class ImportController
{
    private View $view;
    private ImportService $importService;

    public function __construct()
    {
        $viewsPath = dirname(__DIR__, 2) . '/views';
        $this->view = new View($viewsPath);
        $this->importService = new ImportService();
    }

    /**
     * GET /import - Página com formulário para enviar o CSV de estabelecimentos.
     */
    public function formPage(Request $request, Response $response): Response
    {
        $html = $this->view->render('import', ['result' => null]);
        $response->getBody()->write($html);
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * POST /import - Recebe o ficheiro CSV, processa e faz os INSERTs na tabela estabelecimentos.
     * Mostra a mesma página com o resultado (importados + erros) ou devolve JSON se Accept: application/json.
     */
    public function processUpload(Request $request, Response $response): Response
    {
        $uploadedFiles = $request->getUploadedFiles();
        $csvFile = $uploadedFiles['csv_file'] ?? $uploadedFiles['file'] ?? null;

        if ($csvFile === null || $csvFile->getError() !== UPLOAD_ERR_OK) {
            $code = 400;
            $result = ['imported' => 0, 'errors' => [['line' => 0, 'message' => 'Nenhum ficheiro enviado ou erro no upload. Envie um CSV (campo "csv_file" ou "file").']]];
            return $this->respondResult($request, $response, $result, $code);
        }

        $stream = $csvFile->getStream()->detach();
        if (!is_resource($stream)) {
            $result = ['imported' => 0, 'errors' => [['line' => 0, 'message' => 'Não foi possível ler o ficheiro.']]];
            return $this->respondResult($request, $response, $result, 400);
        }

        try {
            $result = $this->importService->importFromStream($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            return $this->respondResult($request, $response, $result, 200);
        } catch (\Throwable $e) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            $result = ['imported' => 0, 'errors' => [['line' => 0, 'message' => $e->getMessage()]]];
            return $this->respondResult($request, $response, $result, 500);
        }
    }

    private function respondResult(Request $request, Response $response, array $result, int $code): Response
    {
        $accept = $request->getHeaderLine('Accept') ?? '';
        $wantsJson = str_contains($accept, 'application/json') || ($request->getQueryParams()['json'] ?? '') !== '';

        if ($wantsJson) {
            $response->getBody()->write(json_encode($result));
            return $response
                ->withStatus($code)
                ->withHeader('Content-Type', 'application/json');
        }

        $html = $this->view->render('import', ['result' => $result]);
        $response->getBody()->write($html);
        return $response
            ->withStatus($code)
            ->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }
}
