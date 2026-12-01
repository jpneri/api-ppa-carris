<?php

declare(strict_types=1);

namespace PpaCarris\Api\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use PpaCarris\Api\Auth\JWTService;

class AuthMiddleware implements MiddlewareInterface
{
    private JWTService $jwtService;

    public function __construct()
    {
        $this->jwtService = new JWTService();
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        $authorizationHeader = $request->getHeaderLine('Authorization');
        $token = $this->jwtService->extractTokenFromHeader($authorizationHeader);

        if (!$token) {
            return $this->errorResponse('Token de autorização não fornecido ou formato inválido. Use: Authorization: Bearer <token>', 401, 'token_missing');
        }

        try {
            $decoded = $this->jwtService->validateToken($token);
            $userData = $decoded['data'] ?? [];
            
            // Garantir que userData é um array
            if (is_object($userData)) {
                $userData = (array) $userData;
            }
            if (!is_array($userData)) {
                $userData = [];
            }
            
            $request = $request->withAttribute('user', $userData);
            $request = $request->withAttribute('user_id', $userData['user_id'] ?? null);
            return $handler->handle($request);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 401, 'invalid_token');
        }
    }

    private function errorResponse(string $message, int $statusCode, string $errorCode = ''): Response
    {
        $response = new \Slim\Psr7\Response($statusCode);
        $body = [
            'error' => true,
            'message' => $message,
            'code' => $statusCode,
        ];
        if ($errorCode !== '') {
            $body['error_code'] = $errorCode;
        }
        $response->getBody()->write(json_encode($body));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
