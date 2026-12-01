<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Auth\AuthService;

class AuthController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    /**
     * POST /api/v1/auth/login - Solicitação de acesso (nome + e-mail).
     * Envia um link por e-mail para o utilizador fazer login. O link expira em 15 min e é de uso único.
     */
    public function login(Request $request, Response $response): Response
    {
        try {
            $data = $request->getParsedBody();
            $email = $data['email'] ?? '';
            $name = $data['nome'] ?? $data['name'] ?? '';

            if ($email === '') {
                return $this->json($response, ['message' => 'E-mail é obrigatório'], 400);
            }

            $this->authService->requestLoginToken($email, (string) $name);

            return $this->json($response, [
                'message' => 'Foi enviado um link de acesso para o seu e-mail. Verifique a sua caixa de entrada (e a pasta de spam).',
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/auth/token?email=... — Devolve o JWT do utilizador com o e-mail indicado.
     * Só devolve token se o utilizador já tiver registo em jwt_tokens (já validou via link por e-mail).
     */
    public function getTokenByEmail(Request $request, Response $response): Response
    {
        try {
            $email = $request->getQueryParams()['email'] ?? '';
            if ($email === '') {
                return $this->json($response, ['message' => 'E-mail é obrigatório'], 400);
            }

            $token = $this->authService->getTokenByEmail($email);
            return $this->json($response, ['token' => $token], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/auth/logout - Invalida o token atual (logout).
     * Requer JWT no header. Após o logout, o token deixa de ser aceite; o utilizador precisa de fazer login novamente para obter um novo token.
     */
    public function logout(Request $request, Response $response): Response
    {
        try {
            $this->authService->logoutFromHeader($request->getHeaderLine('Authorization'));
            return $this->json($response, ['message' => 'Logout efetuado com sucesso'], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
