<?php

declare(strict_types=1);

namespace PpaCarris\Api\Auth;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\App;
use PpaCarris\Api\Config\Database;
use PpaCarris\Api\Config\Mail;
use PpaCarris\Api\Mail\MailService;

/**
 * Cria e valida tokens de acesso (magic link): persistência em auth_tokens e envio por e-mail.
 */
class AuthTokenService
{
    private Connection $db;
    private JWTService $jwtService;
    private MailService $mailService;

    public function __construct(
        ?JWTService $jwtService = null,
        ?MailService $mailService = null
    ) {
        $this->db = Database::getConnection();
        $this->jwtService = $jwtService ?? new JWTService();
        $this->mailService = $mailService ?? new MailService();
    }

    /**
     * Gera token único, persiste em auth_tokens, invalida JWT antigos e envia link por e-mail.
     * Não valida utilizador nem rate limit (feito pelo AuthService).
     */
    public function createAndSendToken(int $userId, string $email, string $name): void
    {
        $config = App::getConfig();
        $expirationMinutes = $config['auth_link']['expiration_minutes'];
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $timezone = new \DateTimeZone($config['app']['timezone']);
        $utcTimezone = new \DateTimeZone('UTC');
        $expiresAt = (new \DateTimeImmutable('now', $timezone))
            ->modify("+{$expirationMinutes} minutes")
            ->setTimezone($utcTimezone);

        $this->db->beginTransaction();
        try {
            $this->db->insert('auth_tokens', [
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            ]);

            $tokens = $this->db->fetchAllAssociative(
                'SELECT id FROM auth_tokens WHERE user_id = ? ORDER BY created_at DESC',
                [$userId]
            );

            if (count($tokens) > 1) {
                $mostRecentTokenId = (int) $tokens[0]['id'];
                $this->db->executeStatement(
                    'DELETE FROM auth_tokens WHERE user_id = ? AND id != ?',
                    [$userId, $mostRecentTokenId]
                );
            }

            $this->db->executeStatement(
                'DELETE FROM jwt_tokens WHERE user_id = ?',
                [$userId]
            );

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }

        $mailConfig = Mail::getConfig();
        $baseUrl = $mailConfig['verify_base_url'];
        $verifyUrl = $baseUrl . '/verify?token=' . urlencode($plainToken);

        $this->mailService->sendLoginLink($email, $name, $verifyUrl);
    }

    /**
     * Valida o token na tabela auth_tokens, marca como usado, atualiza last_login e devolve user + JWT.
     *
     * @return array{user: array, token: string}
     */
    public function verifyAndLogin(string $plainToken, callable $getUserById): array
    {
        $plainToken = trim($plainToken);
        if ($plainToken === '') {
            throw new \Exception('Token é obrigatório', 400);
        }

        $tokenHash = hash('sha256', $plainToken);
        $config = App::getConfig();
        $timezone = new \DateTimeZone($config['app']['timezone']);
        $utcTimezone = new \DateTimeZone('UTC');
        $now = (new \DateTimeImmutable('now', $timezone))->setTimezone($utcTimezone);
        $nowFormatted = $now->format('Y-m-d H:i:s');

        $row = $this->db->fetchAssociative(
            'SELECT id, user_id, expires_at, used_at FROM auth_tokens WHERE token_hash = ?',
            [$tokenHash]
        );

        if (!$row) {
            throw new \Exception('Link inválido ou expirado', 401);
        }

        if ($row['used_at'] !== null) {
            throw new \Exception('Este link já foi utilizado', 401);
        }

        if ($row['expires_at'] < $nowFormatted) {
            throw new \Exception('Link expirado', 401);
        }

        $this->db->update(
            'auth_tokens',
            ['used_at' => $nowFormatted],
            ['id' => $row['id']]
        );

        $this->db->update(
            'usuarios',
            ['last_login_at' => $nowFormatted],
            ['id' => $row['user_id']]
        );

        $user = $getUserById((int) $row['user_id']);
        if (!$user) {
            throw new \Exception('Utilizador não encontrado', 404);
        }

        $token = $this->jwtService->generateToken($user);

        return [
            'user' => $user,
            'token' => $token,
        ];
    }
}
