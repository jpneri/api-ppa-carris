<?php

declare(strict_types=1);

namespace PpaCarris\Api\Config;

class App
{
    /**
     * Lê variável de ambiente: $_ENV primeiro (compatível com hostings que restringem getenv), depois getenv().
     */
    public static function env(string $key, $default = null)
    {
        $v = $_ENV[$key] ?? getenv($key);
        return $v === false || $v === null ? $default : $v;
    }

    /**
     * Carrega as variáveis de ambiente do arquivo .env
     */
    public static function loadEnvironment(): void
    {
        $path = dirname(__DIR__, 2);
        if (file_exists($path . '/.env')) {
            $dotenv = \Dotenv\Dotenv::createImmutable($path);
            $dotenv->load();
        }
        if (self::env('APP_ENV') === null) {
            putenv('APP_ENV=development');
            $_ENV['APP_ENV'] = 'development';
        }

        // Em produção, falhar explicitamente se uma configuração obrigatória faltar.
        if (self::env('APP_ENV') === 'production') {
            $obrigatorias = ['APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'JWT_SECRET', 'ADMIN_JWT_SECRET'];
            foreach ($obrigatorias as $chave) {
                if ((string) self::env($chave) === '') {
                    throw new \RuntimeException('Variavel de ambiente obrigatoria nao configurada: ' . $chave);
                }
            }
        }
    }

    /**
     * Obtém a configuração da aplicação (a partir do ambiente)
     */
    public static function getConfig(): array
    {
        return [
            'app' => [
                'name' => self::env('APP_NAME') ?: 'PPA Carris API',
                'env' => self::env('APP_ENV') ?: 'development',
                'debug' => filter_var(self::env('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN) ?: false,
                'timezone' => self::env('APP_TIMEZONE') ?: 'Europe/Lisbon',
                'url' => self::env('APP_URL') ?: '',
            ],
            'jwt' => [
                'secret' => self::env('JWT_SECRET') ?: '',
                'algorithm' => self::env('JWT_ALGORITHM') ?: 'HS256',
                // 100 anos em segundos (só renova ao fazer logout e novo login)
                'expiration' => (int) (self::env('JWT_EXPIRATION') ?: 3155760000),
            ],
            'admin_jwt' => [
                'secret' => self::env('ADMIN_JWT_SECRET') ?: '',
                'algorithm' => self::env('ADMIN_JWT_ALGORITHM') ?: 'HS256',
                'expiration' => (int) (self::env('ADMIN_JWT_EXPIRATION') ?: 86400),
            ],
            'cors' => [
                'allowed_origins' => explode(',', self::env('CORS_ALLOWED_ORIGINS') ?: '*'),
                'allowed_methods' => explode(',', self::env('CORS_ALLOWED_METHODS') ?: 'GET,POST,PUT,DELETE,OPTIONS'),
                'allowed_headers' => explode(',', self::env('CORS_ALLOWED_HEADERS') ?: 'Content-Type,Authorization'),
            ],
            'auth_link' => [
                'expiration_minutes' => (int) (self::env('AUTH_LINK_EXPIRATION_MINUTES') ?: 15),
                'rate_limit_per_email_per_minutes' => (int) (self::env('AUTH_RATE_LIMIT_WINDOW_MINUTES') ?: 15),
                'rate_limit_max_requests' => (int) (self::env('AUTH_RATE_LIMIT_MAX_REQUESTS') ?: 3),
                'after_verify_redirect_url' => rtrim((string) (self::env('AUTH_AFTER_VERIFY_REDIRECT_URL') ?: ''), '/'),
            ],
        ];
    }

    public static function setTimezone(): void
    {
        $config = self::getConfig();
        date_default_timezone_set($config['app']['timezone']);
    }

    public static function setErrorHandling(): void
    {
        $config = self::getConfig();
        if ($config['app']['debug']) {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
        } else {
            error_reporting(0);
            ini_set('display_errors', '0');
        }
    }
}
