<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use PpaCarris\Api\Admin\Auth\AdminJWTService;
use Slim\Psr7\Response as SlimResponse;

class AdminJwtMiddleware implements MiddlewareInterface
{
    private AdminJWTService $jwt;

    public function __construct()
    {
        $this->jwt = new AdminJWTService();
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        $token = $this->jwt->extractTokenFromHeader($request->getHeaderLine('Authorization'));
        if (!$token) {
            return $this->error('Token de autorização não fornecido. Use: Authorization: Bearer <token>', 401, 'token_missing');
        }

        try {
            $decoded = $this->jwt->validateToken($token);
            $admin = $decoded['data'] ?? [];
            if (!is_array($admin)) {
                $admin = [];
            }
            $request = $request
                ->withAttribute('admin', $admin)
                ->withAttribute('admin_id', $admin['admin_id'] ?? null)
                ->withAttribute('admin_role', $admin['role'] ?? null)
                ->withAttribute('admin_municipio_id', $admin['municipio_id'] ?? null)
                ->withAttribute('admin_token', $token);
            return $handler->handle($request);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 401, 'invalid_token');
        }
    }

    private function error(string $message, int $code, string $errorCode): Response
    {
        $response = new SlimResponse($code);
        $response->getBody()->write(json_encode([
            'error' => true,
            'message' => $message,
            'code' => $code,
            'error_code' => $errorCode,
        ], JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
