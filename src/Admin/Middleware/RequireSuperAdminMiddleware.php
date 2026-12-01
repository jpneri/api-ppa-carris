<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

class RequireSuperAdminMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $role = $request->getAttribute('admin_role');
        if ($role !== 'super_admin') {
            $response = new SlimResponse(403);
            $response->getBody()->write(json_encode([
                'error' => true,
                'message' => 'Acesso restrito a super administradores',
                'code' => 403,
                'error_code' => 'forbidden',
            ], JSON_UNESCAPED_UNICODE));
            return $response->withHeader('Content-Type', 'application/json');
        }
        return $handler->handle($request);
    }
}
