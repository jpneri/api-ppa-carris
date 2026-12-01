<?php

declare(strict_types=1);

namespace PpaCarris\Api\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

/**
 * Garante que pedidos multipart/form-data tenham o parsed body preenchido a partir de $_POST.
 * O BodyParsingMiddleware do Slim não faz parse de multipart, e em alguns ambientes
 * getParsedBody() vem null. Este middleware corrige isso.
 */
class MultipartParsingMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $contentType = (string) $request->getHeaderLine('Content-Type');
        if (str_starts_with($contentType, 'multipart/form-data') && !empty($_POST)) {
            $parsed = $request->getParsedBody();
            if (!\is_array($parsed) || empty($parsed)) {
                $request = $request->withParsedBody($_POST);
            }
        }

        return $handler->handle($request);
    }
}
