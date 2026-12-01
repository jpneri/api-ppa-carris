<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

use Slim\Factory\AppFactory;

require_once __DIR__ . '/vendor/autoload.php';

try {
    PpaCarris\Api\Config\App::loadEnvironment();
    PpaCarris\Api\Config\App::setTimezone();
    PpaCarris\Api\Config\App::setErrorHandling();
} catch (Throwable $e) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['error' => 'Erro ao inicializar: ' . $e->getMessage()]);
    exit(1);
}

$app = AppFactory::create();

$basePath = PpaCarris\Api\Config\App::env('APP_BASE_PATH', '');
if ($basePath !== '') {
    $app->setBasePath(rtrim($basePath, '/'));
}

$app->addRoutingMiddleware();

$config = PpaCarris\Api\Config\App::getConfig();
$displayErrorDetails = $config['app']['debug'];
$logErrors = true;
$logErrorDetails = $config['app']['debug'];

$errorMiddleware = $app->addErrorMiddleware($displayErrorDetails, $logErrors, $logErrorDetails);
$errorMiddleware->setDefaultErrorHandler(new PpaCarris\Api\Middleware\ErrorHandler($app));

$app->add(new PpaCarris\Api\Middleware\MultipartParsingMiddleware());
$app->addBodyParsingMiddleware();
$app->add(new PpaCarris\Api\Middleware\CorsMiddleware());

return $app;
