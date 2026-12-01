<?php

declare(strict_types=1);

namespace PpaCarris\Api\Auth;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\App;
use PpaCarris\Api\Config\Database;

/**
 * Limita o número de pedidos de link de acesso por utilizador (proteção contra spam).
 */
class AuthRateLimiter
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * @throws \Exception 429 se o utilizador exceder o limite na janela configurada
     */
    public function enforce(int $userId): void
    {
        $config = App::getConfig();
        $windowMinutes = $config['auth_link']['rate_limit_per_email_per_minutes'];
        $maxRequests = $config['auth_link']['rate_limit_max_requests'];
        $timezone = new \DateTimeZone($config['app']['timezone']);
        $utcTimezone = new \DateTimeZone('UTC');
        $since = (new \DateTimeImmutable('now', $timezone))
            ->modify("-{$windowMinutes} minutes")
            ->setTimezone($utcTimezone)
            ->format('Y-m-d H:i:s');

        $count = $this->db->fetchOne(
            'SELECT COUNT(*) FROM auth_tokens WHERE user_id = ? AND created_at > ?',
            [$userId, $since]
        );

        if ((int) $count >= $maxRequests) {
            throw new \Exception(
                "Muitas tentativas. Tente novamente dentro de {$windowMinutes} minutos.",
                429
            );
        }
    }
}
