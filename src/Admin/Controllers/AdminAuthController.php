<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Auth\AdminJWTService;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminAuthController
{
    private function publicAdmin(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nome' => $row['nome'],
            'email' => $row['email'],
            'role' => $row['role'],
            'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
            'ativo' => (int) $row['ativo'] === 1,
        ];
    }

    public function login(Request $request, Response $response): Response
    {
        $body = (array) ($request->getParsedBody() ?? []);
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? $body['senha'] ?? '');

        if ($email === '' || $password === '') {
            return AdminJson::error('Email e senha são obrigatórios', 422, 'validation');
        }

        $db = Database::getConnection();
        $row = $db->fetchAssociative(
            'SELECT * FROM admin_users WHERE email = ? LIMIT 1',
            [$email]
        );
        if (!$row || !(int) $row['ativo']) {
            return AdminJson::error('Credenciais inválidas', 401, 'invalid_credentials');
        }
        if (!password_verify($password, $row['password_hash'])) {
            return AdminJson::error('Credenciais inválidas', 401, 'invalid_credentials');
        }

        $jwt = new AdminJWTService();
        $token = $jwt->generateToken($row);
        $db->executeStatement(
            'UPDATE admin_users SET last_login_at = NOW() WHERE id = ?',
            [(int) $row['id']]
        );

        return AdminJson::ok([
            'token' => $token,
            'expires_in' => $jwt->getExpirationSeconds(),
            'admin' => $this->publicAdmin($row),
        ]);
    }

    public function me(Request $request, Response $response): Response
    {
        $admin = $request->getAttribute('admin') ?? [];
        $db = Database::getConnection();
        $row = $db->fetchAssociative('SELECT * FROM admin_users WHERE id = ?', [(int) ($admin['admin_id'] ?? 0)]);
        if (!$row) {
            return AdminJson::error('Admin não encontrado', 404);
        }
        $out = $this->publicAdmin($row);
        if ($row['municipio_id']) {
            $mun = $db->fetchAssociative('SELECT id, nome FROM municipios WHERE id = ?', [(int) $row['municipio_id']]);
            $out['municipio'] = $mun ?: null;
        }
        return AdminJson::ok(['admin' => $out]);
    }

    public function logout(Request $request, Response $response): Response
    {
        $token = $request->getAttribute('admin_token');
        if ($token) {
            try {
                (new AdminJWTService())->invalidateToken($token);
            } catch (\Exception $e) {
                // ignore
            }
        }
        return AdminJson::ok(['ok' => true]);
    }
}
