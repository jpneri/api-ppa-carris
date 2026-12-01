#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito a CLI');
}

/**
 * Importa estabelecimentos a partir do CSV via terminal.
 * Por defeito usa Estabelecimento.csv na raiz do projeto.
 *
 * Uso: php scripts/import-csv.php
 *      php scripts/import-csv.php /caminho/para/ficheiro.csv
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

$csvPath = $argv[1] ?? $baseDir . DIRECTORY_SEPARATOR . 'Estabelecimento.csv';

if (!is_readable($csvPath)) {
    fwrite(STDERR, 'Ficheiro não encontrado ou não legível: ' . $csvPath . PHP_EOL);
    exit(1);
}

$stream = fopen($csvPath, 'r');
if ($stream === false) {
    fwrite(STDERR, 'Não foi possível abrir o ficheiro: ' . $csvPath . PHP_EOL);
    exit(1);
}

$importService = new PpaCarris\Api\Import\ImportService();

try {
    $result = $importService->importFromStream($stream);
} finally {
    fclose($stream);
}

echo 'Importação concluída.' . PHP_EOL;
echo 'Importados: ' . $result['imported'] . PHP_EOL;
echo 'Erros: ' . count($result['errors']) . PHP_EOL;

if (!empty($result['errors'])) {
    foreach ($result['errors'] as $err) {
        fwrite(STDERR, '  Linha ' . $err['line'] . ': ' . $err['message'] . PHP_EOL);
    }
}

exit(count($result['errors']) > 0 ? 1 : 0);
