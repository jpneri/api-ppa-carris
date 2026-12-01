<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\User\UserService;

class UserController
{
    /**
     * POST /api/v1/users - Cria um novo utilizador (nome, email).
     * Body JSON: { "nome": "...", "email": "..." }
     */
    public function create(Request $request, Response $response): Response
    {
        try {
            $userService = new UserService();
            $data = $this->getRequestBody($request);
            $nome = $data['nome'] ?? $data['name'] ?? '';
            $email = $data['email'] ?? '';

            $user = $userService->createUser(
                (string) $nome,
                (string) $email
            );

            return $this->json($response, [
                'message' => 'Utilizador criado com sucesso',
                'user' => $user,
            ], 201);
        } catch (\Throwable $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            $message = $e->getMessage();
            return $this->json($response, ['message' => $message], $code);
        }
    }

    /**
     * Obtém o body da requisição como array (suporta getParsedBody ou body bruto JSON).
     */
    private function getRequestBody(Request $request): array
    {
        $data = $request->getParsedBody();
        if (is_array($data)) {
            return $data;
        }
        $raw = (string) $request->getBody();
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
