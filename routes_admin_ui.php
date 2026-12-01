<?php

declare(strict_types=1);

use PpaCarris\Api\Admin\Controllers\AdminUiController;

/** UI do painel admin — /admin/* (Twig); dados via /api/admin/v1 */
$app->get('/admin', [AdminUiController::class, 'home']);
$app->get('/admin/', [AdminUiController::class, 'home']);
$app->get('/admin/login', [AdminUiController::class, 'login']);
$app->get('/admin/dashboard', [AdminUiController::class, 'dashboard']);
$app->get('/admin/estabelecimentos', [AdminUiController::class, 'estabelecimentos']);
$app->get('/admin/pontos-interesse', [AdminUiController::class, 'pontosInteresse']);
$app->get('/admin/administradores', [AdminUiController::class, 'administradores']);
$app->get('/admin/gerentes', [AdminUiController::class, 'gerentes']);
$app->get('/admin/contas-municipio', [AdminUiController::class, 'contasMunicipio']);
$app->get('/admin/estatisticas/utilizadores', [AdminUiController::class, 'estatisticas']);
