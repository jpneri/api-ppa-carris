#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito a CLI');
}

/**
 * Script para Cron: limpa a tabela auth_tokens.
 * Regra: remove tokens que já expiraram (expires_at < NOW()) OU que foram criados há mais de 15 minutos.
 * Mesmo que o comando rode frequentemente, só remove tokens expirados ou antigos (criados há mais de 15 minutos).
 *
 * Uso: php scripts/cleanup-auth-tokens.php
 * Cron (ex.: a cada hora): 0 * * * * cd /caminho/para/api-ppa-carris && php scripts/cleanup-auth-tokens.php
 */

$baseDir = dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';

try {
    PpaCarris\Api\Config\App::loadEnvironment();
    PpaCarris\Api\Config\App::setTimezone();
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro ao carregar ambiente: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$db = PpaCarris\Api\Config\Database::getConnection();

try {
    $deleted = $db->executeStatement(
        'DELETE FROM auth_tokens WHERE expires_at < NOW() OR created_at < NOW() - INTERVAL 15 MINUTE'
    );
    if (php_sapi_name() === 'cli') {
        echo date('Y-m-d H:i:s') . ' - auth_tokens cleanup: ' . $deleted . ' registo(s) removido(s).' . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro ao limpar auth_tokens: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

exit(0);
