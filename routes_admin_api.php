<?php

declare(strict_types=1);

use Slim\Routing\RouteCollectorProxy;
use PpaCarris\Api\Admin\Middleware\AdminJwtMiddleware;
use PpaCarris\Api\Admin\Middleware\RequireSuperAdminMiddleware;
use PpaCarris\Api\Admin\Controllers\AdminAuthController;
use PpaCarris\Api\Admin\Controllers\AdminMetaController;
use PpaCarris\Api\Admin\Controllers\AdminStatsController;
use PpaCarris\Api\Admin\Controllers\AdminEstabelecimentosController;
use PpaCarris\Api\Admin\Controllers\AdminPontosInteresseController;
use PpaCarris\Api\Admin\Controllers\AdminAdministradoresController;
use PpaCarris\Api\Admin\Controllers\AdminGerentesController;
use PpaCarris\Api\Admin\Controllers\AdminContasMunicipioController;
use PpaCarris\Api\Middleware\ApiJsonMiddleware;

/** Rotas API do painel admin — prefixo /api/admin/v1 (não altera /api/v1) */
$app->group('/api/admin/v1', function (RouteCollectorProxy $group) {
    $group->post('/auth/login', [AdminAuthController::class, 'login']);

    $auth = new AdminJwtMiddleware();
    $super = new RequireSuperAdminMiddleware();

    $group->post('/auth/logout', [AdminAuthController::class, 'logout'])->add($auth);
    $group->get('/auth/me', [AdminAuthController::class, 'me'])->add($auth);

    $group->get('/meta/municipios', [AdminMetaController::class, 'municipios'])->add($auth);
    $group->get('/meta/categorias', [AdminMetaController::class, 'categorias'])->add($auth);
    $group->get('/meta/status', [AdminMetaController::class, 'status'])->add($auth);

    $group->get('/stats/dashboard', [AdminStatsController::class, 'dashboard'])->add($auth);
    $group->get('/stats/utilizadores', [AdminStatsController::class, 'utilizadores'])->add($super)->add($auth);

    $group->get('/estabelecimentos', [AdminEstabelecimentosController::class, 'index'])->add($super)->add($auth);
    $group->post('/estabelecimentos', [AdminEstabelecimentosController::class, 'store'])->add($super)->add($auth);
    $group->get('/estabelecimentos/{id:\d+}', [AdminEstabelecimentosController::class, 'show'])->add($super)->add($auth);
    $group->put('/estabelecimentos/{id:\d+}', [AdminEstabelecimentosController::class, 'update'])->add($super)->add($auth);
    $group->patch('/estabelecimentos/{id:\d+}', [AdminEstabelecimentosController::class, 'update'])->add($super)->add($auth);
    $group->patch('/estabelecimentos/{id:\d+}/status', [AdminEstabelecimentosController::class, 'updateStatus'])->add($super)->add($auth);
    $group->delete('/estabelecimentos/{id:\d+}', [AdminEstabelecimentosController::class, 'destroy'])->add($super)->add($auth);

    $group->get('/pontos-interesse', [AdminPontosInteresseController::class, 'index'])->add($auth);
    $group->post('/pontos-interesse', [AdminPontosInteresseController::class, 'store'])->add($auth);
    $group->get('/pontos-interesse/{id:\d+}', [AdminPontosInteresseController::class, 'show'])->add($auth);
    $group->put('/pontos-interesse/{id:\d+}', [AdminPontosInteresseController::class, 'update'])->add($auth);
    $group->patch('/pontos-interesse/{id:\d+}', [AdminPontosInteresseController::class, 'update'])->add($auth);
    $group->patch('/pontos-interesse/{id:\d+}/status', [AdminPontosInteresseController::class, 'updateStatus'])->add($auth);
    $group->delete('/pontos-interesse/{id:\d+}', [AdminPontosInteresseController::class, 'destroy'])->add($auth);

    $group->get('/administradores', [AdminAdministradoresController::class, 'index'])->add($super)->add($auth);
    $group->post('/administradores', [AdminAdministradoresController::class, 'store'])->add($super)->add($auth);
    $group->put('/administradores/{id:\d+}', [AdminAdministradoresController::class, 'update'])->add($super)->add($auth);
    $group->patch('/administradores/{id:\d+}', [AdminAdministradoresController::class, 'update'])->add($super)->add($auth);
    $group->patch('/administradores/{id:\d+}/ativo', [AdminAdministradoresController::class, 'toggleAtivo'])->add($super)->add($auth);
    $group->delete('/administradores/{id:\d+}', [AdminAdministradoresController::class, 'destroy'])->add($super)->add($auth);

    $group->get('/gerentes', [AdminGerentesController::class, 'index'])->add($super)->add($auth);
    $group->patch('/gerentes/{estabelecimento_id:\d+}/status', [AdminGerentesController::class, 'updateStatus'])->add($super)->add($auth);
    $group->delete('/gerentes/{estabelecimento_id:\d+}', [AdminGerentesController::class, 'destroy'])->add($super)->add($auth);

    $group->get('/contas-municipio', [AdminContasMunicipioController::class, 'index'])->add($super)->add($auth);
    $group->post('/contas-municipio', [AdminContasMunicipioController::class, 'store'])->add($super)->add($auth);
    $group->put('/contas-municipio/{id:\d+}', [AdminContasMunicipioController::class, 'update'])->add($super)->add($auth);
    $group->patch('/contas-municipio/{id:\d+}', [AdminContasMunicipioController::class, 'update'])->add($super)->add($auth);
    $group->patch('/contas-municipio/{id:\d+}/ativo', [AdminContasMunicipioController::class, 'toggleAtivo'])->add($super)->add($auth);
    $group->delete('/contas-municipio/{id:\d+}', [AdminContasMunicipioController::class, 'destroy'])->add($super)->add($auth);
})->add(new ApiJsonMiddleware());
