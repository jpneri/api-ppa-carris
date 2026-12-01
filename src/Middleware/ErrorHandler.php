<?php

declare(strict_types=1);

namespace PpaCarris\Api\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Throwable;

/**
 * Manipulador global de erros: qualquer exceção não tratada nas rotas
 * é convertida numa resposta JSON com mensagem e tipo do erro.
 */
class ErrorHandler
{
    private App $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    public function __invoke(
        Request $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails
    ): Response {
        $status = $this->getHttpStatus($exception);
        $payload = [
            'error' => $displayErrorDetails ? $exception->getMessage() : 'Erro interno',
            'type' => $displayErrorDetails ? $this->getShortType($exception) : 'internal_error',
        ];

        if ($displayErrorDetails) {
            $payload['details'] = [
                'class' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode(),
            ];
            if ($exception->getPrevious() instanceof Throwable) {
                $payload['details']['previous'] = [
                    'message' => $exception->getPrevious()->getMessage(),
                    'type' => get_class($exception->getPrevious()),
                ];
            }
        }

        $response = $this->app->getResponseFactory()->createResponse($status);
        $response->getBody()->write(json_encode($payload));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($status);
    }

    private function getHttpStatus(Throwable $exception): int
    {
        $code = $exception->getCode();
        if (is_int($code) && $code >= 400 && $code < 600) {
            return $code;
        }
        return 500;
    }

    private function getShortType(Throwable $exception): string
    {
        $class = get_class($exception);
        $parts = explode('\\', $class);
        return end($parts);
    }
}
