<?php

declare(strict_types=1);

use Slim\Routing\RouteCollectorProxy;

// Servir fotos de estabelecimentos (storage/uploads/foto_estabelecimento/{id}/{filename})
$app->get('/foto_estabelecimento/{id:\d+}/{filename}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'servirFoto']);
// Servir imagens de posts (storage/uploads/post_imagem/{id}/{filename})
$app->get('/foto_post/{id:\d+}/{filename}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'servirFotoPost']);

// Link do e-mail: GET /verify?token=... — valida token, redireciona ou mostra página de sucesso/erro
$app->get('/verify', [PpaCarris\Api\Controllers\WebController::class, 'verifyPage']);

// Página de sucesso: acesso liberado
$app->get('/sucesso', [PpaCarris\Api\Controllers\WebController::class, 'successPage']);

// Raiz da API: evita 404 quando o .htaccess redireciona / para /api/
$app->get('/api', function ($request, $response) {
    $response->getBody()->write(json_encode([
        'name' => 'PPA Carris API',
        'docs' => '/doc',
        'api' => '/api/v1',
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});
$app->get('/api/', function ($request, $response) {
    $response->getBody()->write(json_encode([
        'name' => 'PPA Carris API',
        'docs' => '/doc',
        'api' => '/api/v1',
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});

// Documentação estática em /doc
$app->get('/doc', [PpaCarris\Api\Controllers\DocController::class, 'redirectToIndex']);
$app->get('/doc/', [PpaCarris\Api\Controllers\DocController::class, 'index']);
$app->get('/doc/{path:.+}', [PpaCarris\Api\Controllers\DocController::class, 'asset']);

// API v1
$app->group('/api/v1', function (RouteCollectorProxy $group) {
    $group->post('/users', [PpaCarris\Api\Controllers\UserController::class, 'create']);
    $group->post('/auth/login', [PpaCarris\Api\Controllers\AuthController::class, 'login']);
    $group->get('/auth/token', [PpaCarris\Api\Controllers\AuthController::class, 'getTokenByEmail']);
    // Logout: invalida o token atual (requer JWT). Só renova token ao fazer login novamente.
    $group->post('/auth/logout', [PpaCarris\Api\Controllers\AuthController::class, 'logout'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Opções (municípios e frequências): Bearer = JWT da tabela jwt_tokens para o utilizador autenticado
    $group->get('/onboarding/options', [PpaCarris\Api\Controllers\OnboardingController::class, 'getOptions'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/onboarding/dados', [PpaCarris\Api\Controllers\OnboardingController::class, 'getDados'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/onboarding/preferences', [PpaCarris\Api\Controllers\OnboardingController::class, 'getPreferences'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->patch('/onboarding/preferences', [PpaCarris\Api\Controllers\OnboardingController::class, 'updatePreferences'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/onboarding/save', [PpaCarris\Api\Controllers\OnboardingController::class, 'save'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/onboarding/search-places', [PpaCarris\Api\Controllers\OnboardingController::class, 'searchPlaces'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/onboarding/confirm-indication', [PpaCarris\Api\Controllers\OnboardingController::class, 'confirmIndication'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->patch('/onboarding/status', [PpaCarris\Api\Controllers\OnboardingController::class, 'updateStatus'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Listar categorias (tabela categorias). Requer JWT.
    $group->post('/categorias', [PpaCarris\Api\Controllers\CategoriasController::class, 'list'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Estabelecimentos mais próximos (Haversine, distância em km)
    $group->post('/estabelecimentos/mais-proximos', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'getMaisProximos']);
    // Busca mapa com filtros (aberto agora, reserva, benefícios, comodidades, categoria, região/perto de mim)
    $group->post('/estabelecimentos/busca_mapa_filtro', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'buscaMapaFiltro']);
    // Favoritar ou remover estabelecimento dos favoritos. Body: estabelecimento_id, acao (favoritar|remover). Requer JWT.
    $group->post('/estabelecimentos/favorito', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'toggleFavorito'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Busca favoritos com os mesmos filtros (apenas estabelecimentos que o utilizador favoritou). Requer JWT.
    $group->post('/estabelecimentos/busca_favoritos_filtro', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'buscaFavoritosFiltro'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Lista posts dos estabelecimentos favoritos do utilizador, ordenados pelos mais recentes. Requer JWT.
    $group->get('/estabelecimentos/posts-favoritos', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'postsFavoritos'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Lista estabelecimentos em que o utilizador é o associado (id_usuario). Requer JWT.
    $group->get('/estabelecimentos/meus', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'meus'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Verifica se o estabelecimento já tem gerente (id_usuario).
    $group->get('/estabelecimentos/{id:\d+}/gerente', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'verificarGerente']);
    // Lista reservas do estabelecimento (apenas utilizador associado id_usuario). Requer JWT.
    $group->get('/estabelecimentos/{id:\d+}/reservas', [PpaCarris\Api\Controllers\ReservasController::class, 'listarPorEstabelecimento'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Lista benefícios do estabelecimento (apenas utilizador associado id_usuario). Requer JWT.
    $group->get('/estabelecimentos/{id:\d+}/beneficios', [PpaCarris\Api\Controllers\BeneficiosController::class, 'listarPorEstabelecimento'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Criar benefício no estabelecimento. Body: nivel_utilizador, titulo_utilizador, relacionamento, necessita_reserva, tipo_beneficio, etc. Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/beneficios', [PpaCarris\Api\Controllers\BeneficiosController::class, 'criar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Lista cartões de fidelidade em uso do estabelecimento. Query: ?status=aberto|concluido|expirado (opcional). Requer JWT.
    $group->get('/estabelecimentos/{id:\d+}/cartoes-fidelidade', [PpaCarris\Api\Controllers\CartoesFidelidadeController::class, 'listarPorEstabelecimento'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Criar/ativar cartão de fidelidade. Body: beneficio_id, usuario_id, progresso_inicial (opcional). Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/cartoes-fidelidade', [PpaCarris\Api\Controllers\CartoesFidelidadeController::class, 'criar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Lista posts do estabelecimento (apenas utilizador associado id_usuario). Requer JWT.
    $group->get('/estabelecimentos/{id:\d+}/posts', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'listarPostsPorEstabelecimento'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Upload de imagem para post. multipart: campo "imagem". Resposta: { "url": "..." }. Requer JWT (apenas gerente).
    $group->post('/estabelecimentos/{id:\d+}/posts/upload-image', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'uploadImagemPost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Criar post no estabelecimento. Body: descricao (obrigatório), tipo, categoria, hashtags, imagem_url_1..5, promocao_*. Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/posts', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'criarPost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Atualizar post do estabelecimento (apenas dono). Body: descricao, tipo, categoria, hashtags, imagem_url_*, promocao_*. Requer JWT.
    $group->patch('/estabelecimentos/{id:\d+}/posts/{postId:\d+}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'atualizarPost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Eliminar post do estabelecimento (apenas dono). Requer JWT.
    $group->delete('/estabelecimentos/{id:\d+}/posts/{postId:\d+}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'eliminarPost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Toggle like no post (curtir/descurtir). Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/posts/{postId:\d+}/like', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'toggleLikePost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Registar visualização do post (uma por utilizador por post, Opção B). Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/posts/{postId:\d+}/view', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'registarVisualizacaoPost'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Atribui cliente (usuario_id) como gerente do estabelecimento. Body: usuario_id. Requer JWT.
    $group->patch('/estabelecimentos/{id:\d+}/gerente', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'atribuirGerente'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Revoga o gerente do estabelecimento (apenas o gerente atual). Requer JWT.
    $group->delete('/estabelecimentos/{id:\d+}/gerente', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'revogarGerente'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Atualização parcial de estabelecimento (apenas utilizador associado id_usuario). Body: nome, morada, email, telefone, categoria_id, horários, comodidades, etc. Requer JWT.
    $group->patch('/estabelecimentos/{id:\d+}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'atualizar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Enviar/atualizar fotos do estabelecimento (apenas gerente). multipart: foto_principal, foto_interior, foto_exterior, foto_cardapio, foto_pratos_bebidas, foto_clientes (vários por campo). Requer JWT.
    $group->post('/estabelecimentos/{id:\d+}/fotos', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'enviarFotos'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Detalhe do estabelecimento por ID (JSON no formato empresa/detalhe). Requer JWT.
    $group->get('/empresa/detalhe/{id:\d+}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'detalhe'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/estabelecimentos/detalhe/{id:\d+}', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'detalhe'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Buscar estabelecimentos por nome (contém o termo, ex: "pi", "pizzaria")
    $group->post('/estabelecimentos/buscar', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'buscarPorNome']);
    // Adicionar estabelecimento indicado pelo utilizador (body: nome, morada; categoria_id opcional). Requer JWT.
    $group->post('/estabelecimentos/adicionar', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'adicionar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Criar estabelecimento completo com todos os campos (horários, comodidades, etc.). Requer JWT.
    $group->post('/estabelecimentos/criar-completo', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'criarCompleto'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Buscar estabelecimentos por morada/nome e categoria (sem filtro por municípios). Requer JWT.
    $group->post('/estabelecimentos/buscar-por-morada', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'buscarPorMorada'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Sugestões: 18 estabelecimentos aleatórios dos municípios das preferências, em 3 grupos de 6. Requer JWT.
    $group->get('/estabelecimentos/sugestoes', [PpaCarris\Api\Controllers\EstabelecimentosController::class, 'sugestoes'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Listar as minhas reservas (com nome, endereço, telefone e foto do estabelecimento). Requer JWT.
    $group->get('/reservas', [PpaCarris\Api\Controllers\ReservasController::class, 'listar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Criar reserva num estabelecimento. Body: estabelecimento_id, data, hora, numero_pessoas, nome_responsavel, contacto_responsavel. Status inicial: aguardando. Requer JWT.
    $group->post('/reservas', [PpaCarris\Api\Controllers\ReservasController::class, 'criar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Atualizar reserva (mesmos dados da criação). Define status para aguardando. Requer JWT.
    $group->patch('/reservas/{id:\d+}', [PpaCarris\Api\Controllers\ReservasController::class, 'atualizar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Cancelar reserva (status = cancelado). Requer JWT.
    $group->post('/reservas/{id:\d+}/cancelar', [PpaCarris\Api\Controllers\ReservasController::class, 'cancelar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Atualização parcial de benefício (apenas dono do estabelecimento). Body: tipo_beneficio, porcentagem_desconto, valor_minimo, data_inicio, data_fim, etc. Requer JWT.
    $group->patch('/beneficios/{id:\d+}', [PpaCarris\Api\Controllers\BeneficiosController::class, 'atualizar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Eliminar benefício (apenas dono do estabelecimento). Requer JWT.
    $group->delete('/beneficios/{id:\d+}', [PpaCarris\Api\Controllers\BeneficiosController::class, 'eliminar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // +1 carimbo no cartão de fidelidade (apenas gerente do estabelecimento). Requer JWT.
    $group->post('/cartoes-fidelidade/{id:\d+}/incrementar', [PpaCarris\Api\Controllers\CartoesFidelidadeController::class, 'incrementar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // Reiniciar cartão expirado (apenas gerente do estabelecimento). Requer JWT.
    $group->post('/cartoes-fidelidade/{id:\d+}/reiniciar', [PpaCarris\Api\Controllers\CartoesFidelidadeController::class, 'reiniciar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    // XP: saldo e transações (requer JWT)
    $group->get('/xp/saldo', [PpaCarris\Api\Controllers\XpController::class, 'getSaldo'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/contagem', [PpaCarris\Api\Controllers\XpController::class, 'getContagem'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/transacoes', [PpaCarris\Api\Controllers\XpController::class, 'getTransacoes'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/xp/adicionar', [PpaCarris\Api\Controllers\XpController::class, 'adicionar'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/xp/remover', [PpaCarris\Api\Controllers\XpController::class, 'remover'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/percurso-semanal/concluidos', [PpaCarris\Api\Controllers\XpController::class, 'getConcluidosSemanaAtual'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/nivel', [PpaCarris\Api\Controllers\XpController::class, 'getNivel'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/tickets', [PpaCarris\Api\Controllers\XpController::class, 'listTickets'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->post('/xp/tickets/deduzir', [PpaCarris\Api\Controllers\XpController::class, 'deduzirTickets'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/xp/tickets/{id:\d+}', [PpaCarris\Api\Controllers\XpController::class, 'getTicket'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
    $group->get('/percurso-semanal/elementos', [PpaCarris\Api\Controllers\XpController::class, 'getElementosPercursoSemanal'])
        ->add(new PpaCarris\Api\Middleware\AuthMiddleware());
})->add(new PpaCarris\Api\Middleware\ApiJsonMiddleware());

// Admin PPA — UI e API dedicadas (não altera rotas /api/v1 acima)
require __DIR__ . '/routes_admin_api.php';
require __DIR__ . '/routes_admin_ui.php';
