<?php

declare(strict_types=1);

namespace PpaCarris\Api\Auth;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Facade de autenticação: delega em AuthRateLimiter e AuthTokenService.
 * Mantém a API pública (requestLoginToken, verifyToken, getUserByEmail, getUserById, getTokenByEmail).
 */
class AuthService
{
    private Connection $db;
    private AuthRateLimiter $rateLimiter;
    private AuthTokenService $tokenService;
    private JWTService $jwtService;

    public function __construct(
        ?AuthRateLimiter $rateLimiter = null,
        ?AuthTokenService $tokenService = null,
        ?JWTService $jwtService = null
    ) {
        $this->db = Database::getConnection();
        $this->rateLimiter = $rateLimiter ?? new AuthRateLimiter();
        $this->tokenService = $tokenService ?? new AuthTokenService();
        $this->jwtService = $jwtService ?? new JWTService();
    }

    /**
     * Solicitação de acesso: verifica e-mail, aplica rate limit, gera e envia link por e-mail.
     */
    public function requestLoginToken(string $email, string $name): void
    {
        $email = trim($email);
        $name = trim($name);

        if ($email === '') {
            throw new \Exception('E-mail é obrigatório', 400);
        }

        $user = $this->getUserByEmail($email);
        if (!$user) {
            throw new \Exception('E-mail não registado. Solicite cadastro.', 404);
        }

        if (isset($user['ativo']) && !$user['ativo']) {
            throw new \Exception('Conta inativa', 403);
        }

        $userId = (int) $user['id'];
        $this->rateLimiter->enforce($userId);

        $this->tokenService->createAndSendToken($userId, $email, $name ?: ($user['nome'] ?? ''));
    }

    /**
     * Valida o token do link, marca como usado e devolve utilizador + JWT.
     */
    public function verifyToken(string $plainToken): array
    {
        return $this->tokenService->verifyAndLogin($plainToken, [$this, 'getUserById']);
    }

    /**
     * Busca utilizador por e-mail (tabela usuarios: id, email, nome, ativo).
     */
    public function getUserByEmail(string $email): ?array
    {
        $user = $this->db->fetchAssociative(
            'SELECT id, email, nome, ativo FROM usuarios WHERE email = ?',
            [$email]
        );
        return $user ?: null;
    }

    /**
     * Devolve um JWT para o utilizador com o e-mail indicado, apenas se já tiver sido validado.
     */
    public function getTokenByEmail(string $email): string
    {
        $email = trim($email);
        if ($email === '') {
            throw new \Exception('E-mail é obrigatório', 400);
        }

        $user = $this->getUserByEmail($email);
        if (!$user) {
            throw new \Exception('E-mail não registado', 404);
        }

        if (isset($user['ativo']) && !$user['ativo']) {
            throw new \Exception('Conta inativa', 403);
        }

        $userId = (int) $user['id'];
        $hasJwtToken = $this->db->fetchOne(
            'SELECT 1 FROM jwt_tokens WHERE user_id = ? LIMIT 1',
            [$userId]
        );

        if (!$hasJwtToken) {
            throw new \Exception(
                'Utilizador ainda não validado. Valide o acesso através do link enviado por e-mail.',
                403
            );
        }

        return $this->jwtService->generateToken($user);
    }

    /**
     * Invalida o token atual (logout). O token deixa de ser aceite; o utilizador precisa de fazer login novamente.
     */
    public function logout(string $token): void
    {
        $this->jwtService->invalidateToken($token);
    }

    /**
     * Logout a partir do header Authorization. Extrai o token e invalida-o.
     */
    public function logoutFromHeader(string $authorizationHeader): void
    {
        $token = $this->jwtService->extractTokenFromHeader($authorizationHeader);
        if ($token === null || $token === '') {
            throw new \Exception('Token não fornecido', 400);
        }
        $this->jwtService->invalidateToken($token);
    }

    /**
     * Busca utilizador por ID (sem dados sensíveis).
     */
    public function getUserById(int $id): ?array
    {
        $user = $this->db->fetchAssociative(
            'SELECT id, email, nome, ativo, last_login_at FROM usuarios WHERE id = ?',
            [$id]
        );
        return $user ?: null;
    }
}
