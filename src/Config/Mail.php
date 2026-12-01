<?php

declare(strict_types=1);

namespace PpaCarris\Api\Config;

/**
 * Configuração de e-mail (envio do link de acesso).
 * Defina no .env: MAIL_FROM_ADDRESS, MAIL_FROM_NAME, APP_URL, AUTH_VERIFY_BASE_URL.
 *
 * AUTH_VERIFY_BASE_URL deve ser a URL base da aplicação onde a rota GET /verify está disponível
 * (ex: ). Não inclua /api — o link gerado será {base}/verify?token=...
 */
class Mail
{
    public static function getConfig(): array
    {
        $appUrl = rtrim((string) (App::env('APP_URL') ?: ''), '/');
        $verifyBaseUrl = App::env('AUTH_VERIFY_BASE_URL');
        if ($verifyBaseUrl !== null && $verifyBaseUrl !== '') {
            $verifyBaseUrl = rtrim($verifyBaseUrl, '/');
            // Garantir que a base do link de verificação NÃO termine em /api (rota web é /verify na raiz)
            if (preg_match('#/api$#', $verifyBaseUrl)) {
                $verifyBaseUrl = preg_replace('#/api$#', '', $verifyBaseUrl);
            }
        } else {
            $verifyBaseUrl = $appUrl;
        }

        return [
            'from_address' => App::env('MAIL_FROM_ADDRESS') ?: 'noreply@example.com',
            'from_name' => App::env('MAIL_FROM_NAME') ?: 'PPA Carris',
            'verify_base_url' => $verifyBaseUrl,
        ];
    }
}
