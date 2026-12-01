<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\Database;
use PpaCarris\Api\Estabelecimentos\BuscaFavoritosFiltroService;
use PpaCarris\Api\Estabelecimentos\BuscaMapaFiltroService;
use PpaCarris\Api\Estabelecimentos\EstabelecimentosSugestoesService;
use PpaCarris\Api\Onboarding\OnboardingService;

class EstabelecimentosController
{
    private OnboardingService $onboardingService;
    private EstabelecimentosSugestoesService $sugestoesService;
    private BuscaMapaFiltroService $buscaMapaFiltroService;
    private BuscaFavoritosFiltroService $buscaFavoritosFiltroService;

    public function __construct()
    {
        $this->onboardingService = new OnboardingService();
        $this->sugestoesService = new EstabelecimentosSugestoesService();
        $this->buscaMapaFiltroService = new BuscaMapaFiltroService();
        $this->buscaFavoritosFiltroService = new BuscaFavoritosFiltroService();
    }

    /**
     * GET /api/v1/empresa/detalhe/{id} - Retorna o detalhe do estabelecimento no formato JSON (mapa pizzaria_lisboa).
     * fotos: lista com { id?, link, img, tipo_foto?, filtro } — link/tipo_foto quando vindo de fotos_estabelecimento.
     */
    public function detalhe(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $row = $db->fetchAssociative(
                'SELECT e.*, c.nome AS categoria_nome,
                 (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal_fe
                 FROM estabelecimentos e
                 LEFT JOIN categorias c ON c.id = e.categoria_id
                 WHERE e.id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );

            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }

            $codigoPostal = $this->extrairCodigoPostal((string) ($row['morada'] ?? ''));

            $imagensDestaque = [];
            $fotoPrincipal = $row['foto_principal'] ?? $row['foto_principal_fe'] ?? null;
            if (!empty($fotoPrincipal)) {
                $imagensDestaque[] = $fotoPrincipal;
            }

            $horariosMap = [
                'Segunda-Feira' => $row['horario_segunda'] ?? null,
                'Terça-Feira' => $row['horario_terca'] ?? null,
                'Quarta-Feira' => $row['horario_quarta'] ?? null,
                'Quinta-Feira' => $row['horario_quinta'] ?? null,
                'Sexta-Feira' => $row['horario_sexta'] ?? null,
                'Sábado' => $row['horario_sabado'] ?? null,
                'Domingo' => $row['horario_domingo'] ?? null,
                'Feriado' => $row['horario_feriados'] ?? null,
            ];
            $horariosArray = [];
            foreach ($horariosMap as $dia => $horario) {
                $horariosArray[] = [
                    'dia' => $dia,
                    'horario' => ($horario !== null && trim((string) $horario) !== '') ? trim((string) $horario) : 'fechado.',
                ];
            }

            $comodidadesParts = array_filter(array_merge(
                $row['comodidades'] ? array_map('trim', explode(',', (string) $row['comodidades'])) : [],
                $row['estacionamento'] ? ['Estacionamento: ' . trim((string) $row['estacionamento'])] : [],
                $row['opcoes_menu'] ? array_map('trim', explode(',', (string) $row['opcoes_menu'])) : [],
                $row['animais_estimacao'] ? ['Petfriendly'] : [],
                $row['pagamentos'] ? ['Aceita cartão'] : []
            ));
            $comodidadesStr = implode(' • ', $comodidadesParts) ?: '';

            $fotosGaleria = [];
            $filtrosUsados = [];
            $tiposFoto = [
                'fotos_interior' => 'interior',
                'fotos_exterior' => 'exterior',
                'fotos_cardapio' => 'menu',
                'fotos_pratos_bebidas' => 'menu',
                'fotos_clientes' => 'de clientes',
            ];
            foreach ($tiposFoto as $col => $filtro) {
                if (!empty($row[$col])) {
                    $urls = array_map('trim', explode(',', (string) $row[$col]));
                    foreach ($urls as $url) {
                        if ($url !== '') {
                            $fotosGaleria[] = ['img' => $url, 'link' => $url, 'filtro' => $filtro];
                            $filtrosUsados[$filtro] = true;
                        }
                    }
                }
            }
            if (empty($fotosGaleria)) {
                $fotosRows = $db->fetchAllAssociative(
                    'SELECT id, tipo_foto, link FROM fotos_estabelecimento WHERE estabelecimento_id = ? ORDER BY id ASC',
                    [$id],
                    [\PDO::PARAM_INT]
                );
                $mapTipoFiltro = [
                    'principal' => 'mostrar todas',
                    'interior' => 'interior',
                    'exterior' => 'exterior',
                    'cardapio' => 'menu',
                    'pratos_bebidas' => 'menu',
                    'clientes' => 'de clientes',
                ];
                foreach ($fotosRows as $fr) {
                    $filtro = $mapTipoFiltro[$fr['tipo_foto']] ?? $fr['tipo_foto'];
                    $fotosGaleria[] = [
                        'id' => (int) $fr['id'],
                        'img' => $fr['link'],
                        'link' => $fr['link'],
                        'tipo_foto' => $fr['tipo_foto'],
                        'filtro' => $filtro,
                    ];
                    $filtrosUsados[$filtro] = true;
                }
            }
            $filtrosFotos = array_merge(['mostrar todas'], array_keys($filtrosUsados));

            $nota = (int) ($row['nota'] ?? 0);
            $classificacao = $nota <= 5 ? (float) $nota : round($nota / 10, 1);

            $avaliacoesLista = [];
            $avaliacoesDestaque = null;
            $avaliacoesCriterios = [];
            $avaliacoesRows = $db->fetchAllAssociative(
                'SELECT a.id, a.nota_variedade, a.nota_limpeza, a.nota_preco, a.nota_localizacao, a.depoimento, a.foto_url AS avaliacao_foto_url, u.nome AS usuario_nome
                 FROM avaliacoes a
                 LEFT JOIN usuarios u ON u.id = a.usuario_id
                 WHERE a.estabelecimento_id = ?
                 ORDER BY a.id ASC',
                [$id],
                [\PDO::PARAM_INT]
            );
            $avaliacaoIds = array_column($avaliacoesRows, 'id');
            $fotosPorAvaliacao = [];
            if (!empty($avaliacaoIds)) {
                try {
                    $placeholders = implode(',', array_fill(0, count($avaliacaoIds), '?'));
                    $fotosRows = $db->fetchAllAssociative(
                        "SELECT avaliacao_id, link FROM fotos_avaliacao WHERE avaliacao_id IN ($placeholders) ORDER BY avaliacao_id, ordem ASC",
                        $avaliacaoIds,
                        array_fill(0, count($avaliacaoIds), \PDO::PARAM_INT)
                    );
                    foreach ($fotosRows as $f) {
                        $aid = (int) $f['avaliacao_id'];
                        if (!isset($fotosPorAvaliacao[$aid])) {
                            $fotosPorAvaliacao[$aid] = [];
                        }
                        $fotosPorAvaliacao[$aid][] = $f['link'];
                    }
                } catch (\Throwable $e) {
                    // Tabela fotos_avaliacao pode não existir
                }
            }
            $somaVariedade = $somaLimpeza = $somaPreco = $somaLocalizacao = 0;
            $countNotas = 0;
            foreach ($avaliacoesRows as $idx => $av) {
                $notaGeral = null;
                $partes = array_filter([$av['nota_variedade'], $av['nota_limpeza'], $av['nota_preco'], $av['nota_localizacao']], fn($v) => $v !== null);
                if (!empty($partes)) {
                    $notaGeral = round((float) array_sum($partes) / count($partes), 1);
                    $somaVariedade += (float) ($av['nota_variedade'] ?? 0);
                    $somaLimpeza += (float) ($av['nota_limpeza'] ?? 0);
                    $somaPreco += (float) ($av['nota_preco'] ?? 0);
                    $somaLocalizacao += (float) ($av['nota_localizacao'] ?? 0);
                    $countNotas++;
                }
                $aid = (int) $av['id'];
                $imagens = $fotosPorAvaliacao[$aid] ?? [];
                $fotoUrl = isset($av['avaliacao_foto_url']) ? trim((string) $av['avaliacao_foto_url']) : '';
                if ($fotoUrl !== '') {
                    array_unshift($imagens, $fotoUrl);
                }
                $item = [
                    'nome' => strtoupper((string) ($av['usuario_nome'] ?? 'Anónimo')),
                    'nota' => $notaGeral ?? 0,
                    'texto' => (string) ($av['depoimento'] ?? ''),
                    'imagens' => $imagens,
                    'util' => 0,
                ];
                $avaliacoesLista[] = $item;
                if ($avaliacoesDestaque === null && !empty(trim($item['texto']))) {
                    $avaliacoesDestaque = $item;
                }
            }
            if ($countNotas > 0) {
                $avaliacoesCriterios = [
                    ['label' => 'Variedade', 'nota' => round($somaVariedade / $countNotas, 1)],
                    ['label' => 'Limpeza', 'nota' => round($somaLimpeza / $countNotas, 1)],
                    ['label' => 'Preço', 'nota' => round($somaPreco / $countNotas, 1)],
                    ['label' => 'Localização', 'nota' => round($somaLocalizacao / $countNotas, 1)],
                ];
            }

            $beneficiosLista = [];
            $beneficiosRows = $db->fetchAllAssociative(
                'SELECT nivel_utilizador, titulo_utilizador, descricao_criterios, tipo_beneficio, porcentagem_desconto, valor_desconto_fixo
                 FROM beneficios WHERE estabelecimento = ?',
                [$row['nome']],
                [\PDO::PARAM_STR]
            );
            foreach ($beneficiosRows as $b) {
                $titulo = 'porque é ' . ($b['nivel_utilizador'] ?? '') . ':';
                if (isset($b['porcentagem_desconto']) && $b['porcentagem_desconto'] !== null && $b['porcentagem_desconto'] !== '') {
                    $texto = $b['porcentagem_desconto'] . '% de desconto reservando pela app';
                } elseif (isset($b['valor_desconto_fixo']) && $b['valor_desconto_fixo'] !== null && $b['valor_desconto_fixo'] !== '') {
                    $texto = $b['valor_desconto_fixo'] . ' € de desconto reservando pela app';
                } else {
                    $texto = (string) ($b['descricao_criterios'] ?? '');
                }
                $beneficiosLista[] = ['nivel' => 1, 'titulo' => $titulo, 'texto' => $texto];
            }

            $postsLista = [];
            try {
                $postsRows = $db->fetchAllAssociative(
                    'SELECT id, tipo, descricao, titulo, imagem_url_1, avatar_url, categoria, hashtags, promocao_validade, promocao_limite, promocao_codigo
                     FROM posts_estabelecimento WHERE estabelecimento_id = ? ORDER BY ordem ASC, id ASC',
                    [$id],
                    [\PDO::PARAM_INT]
                );
                $nomeEstab = (string) ($row['nome'] ?? '');
                foreach ($postsRows as $p) {
                    $post = [
                        'id' => 'estab_' . $id . '_post' . $p['id'],
                        'nome' => $nomeEstab,
                        'desc' => (string) ($p['descricao'] ?? ''),
                        'titulo' => (string) ($p['titulo'] ?? ''),
                        'avatar' => trim((string) ($p['avatar_url'] ?? '')),
                        'tipo' => (int) ($p['tipo'] ?? 1),
                        'categoria' => (string) ($p['categoria'] ?? 'todas'),
                    ];
                    if (!empty(trim((string) ($p['imagem_url_1'] ?? '')))) {
                        $post['img'] = trim((string) $p['imagem_url_1']);
                    }
                    if (!empty(trim((string) ($p['hashtags'] ?? '')))) {
                        $post['hashtags'] = array_map('trim', explode(',', (string) $p['hashtags']));
                    }
                    if ($p['promocao_validade'] !== null || $p['promocao_limite'] !== null || $p['promocao_codigo'] !== null) {
                        $post['promocao'] = [
                            'validade' => (string) ($p['promocao_validade'] ?? ''),
                            'limite' => (string) ($p['promocao_limite'] ?? ''),
                            'codigo' => (string) ($p['promocao_codigo'] ?? ''),
                        ];
                    }
                    $postsLista[] = $post;
                }
            } catch (\Throwable $e) {
                // Tabela posts_estabelecimento pode não existir
            }

            $payload = [
                'id' => $row['externo_id'] ?? (string) $row['id'],
                'id_estabelecimento' => (int) $row['id'],
                'id_usuario' => $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null,
                'nome' => $row['nome'],
                'preco' => trim((string) ($row['faixa_preco'] ?? '')),
                'endereco' => $row['morada'] ?? '',
                'morada' => $row['morada'] !== null ? (string) $row['morada'] : null,
                'codigoPostal' => $codigoPostal,
                'telefone' => $row['telefone'] ?? '',
                'email' => $row['email'] !== null ? trim((string) $row['email']) : null,
                'categoria' => $row['categoria_nome'] ?? '',
                'categoria_id' => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                'classificacao' => $classificacao,
                'totalAvaliacoes' => (int) ($row['qnt_avaliacoes'] ?? 0),
                'imagensDestaque' => $imagensDestaque,
                'descricao' => trim((string) ($row['descricao'] ?? '')),
                'localizacao' => [
                    'lat' => $row['latitude'] !== null ? (float) $row['latitude'] : null,
                    'lng' => $row['longitude'] !== null ? (float) $row['longitude'] : null,
                ],
                'atendimento' => [
                    'status' => 'Consulte horários',
                    'comodidades' => $comodidadesStr,
                    'beneficios' => $beneficiosLista,
                    'horarios' => $horariosArray,
                ],
                'horario_segunda' => $row['horario_segunda'] !== null ? (string) $row['horario_segunda'] : null,
                'horario_terca' => $row['horario_terca'] !== null ? (string) $row['horario_terca'] : null,
                'horario_quarta' => $row['horario_quarta'] !== null ? (string) $row['horario_quarta'] : null,
                'horario_quinta' => $row['horario_quinta'] !== null ? (string) $row['horario_quinta'] : null,
                'horario_sexta' => $row['horario_sexta'] !== null ? (string) $row['horario_sexta'] : null,
                'horario_sabado' => $row['horario_sabado'] !== null ? (string) $row['horario_sabado'] : null,
                'horario_domingo' => $row['horario_domingo'] !== null ? (string) $row['horario_domingo'] : null,
                'horario_feriados' => $row['horario_feriados'] !== null ? (string) $row['horario_feriados'] : null,
                'acessibilidade' => $row['acessibilidade'] !== null ? (string) $row['acessibilidade'] : null,
                'opcoes_servico' => $row['opcoes_servico'] !== null ? (string) $row['opcoes_servico'] : null,
                'pagamentos' => $row['pagamentos'] !== null ? (string) $row['pagamentos'] : null,
                'estacionamento' => $row['estacionamento'] !== null ? (string) $row['estacionamento'] : null,
                'comodidades' => $row['comodidades'] !== null ? (string) $row['comodidades'] : null,
                'animais_estimacao' => $row['animais_estimacao'] !== null ? (string) $row['animais_estimacao'] : null,
                'opcoes_menu' => $row['opcoes_menu'] !== null ? (string) $row['opcoes_menu'] : null,
                'avaliacoes' => [
                    'destaque' => $avaliacoesDestaque,
                    'criterios' => $avaliacoesCriterios,
                    'lista' => $avaliacoesLista,
                ],
                'posts' => $postsLista,
                'fotos' => $fotosGaleria,
                'filtrosFotos' => $filtrosFotos,
            ];

            // Incluir se o estabelecimento está nos favoritos do utilizador autenticado (JWT)
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId > 0) {
                $estaNosFavoritos = $db->fetchOne(
                    'SELECT 1 FROM favoritos WHERE usuario_id = ? AND estabelecimento_id = ?',
                    [$userId, $id],
                    [\PDO::PARAM_INT, \PDO::PARAM_INT]
                );
                $payload['favoritado'] = (bool) $estaNosFavoritos;
            } else {
                $payload['favoritado'] = false;
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function extrairCodigoPostal(string $morada): string
    {
        if (preg_match('/\b(\d{4}-\d{3})\b/', $morada, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * POST /api/v1/estabelecimentos/buscar - Retorna estabelecimentos por nome ou aleatórios.
     * Body (JSON): nome (opcional) — se vazio/ausente, retorna estabelecimentos aleatórios;
     *              limit (opcional) — quantidade máxima de resultados (default 0 = sem limite, max 100).
     */
    public function buscarPorNome(Request $request, Response $response): Response
    {
        try {
            $params = $request->getParsedBody() ?? [];
            $nome = isset($params['nome']) ? trim((string) $params['nome']) : '';
            $limit = isset($params['limit']) ? (int) $params['limit'] : 0;

            if ($limit < 0) {
                $limit = 0;
            }
            if ($limit > 100) {
                $limit = 100;
            }

            $db = Database::getConnection();

            if ($nome === '') {
                // Nome vazio: listar estabelecimentos aleatórios (foto principal em fotos_estabelecimento)
                $sql = 'SELECT e.id, e.id_usuario, e.nome, e.morada, e.municipio_id, e.categoria_id, e.latitude, e.longitude, e.telefone, e.email, e.qnt_avaliacoes, e.nota,
                        (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal
                        FROM estabelecimentos e
                        ORDER BY RAND()';
                $paramsQ = [];
                $types = [];
                if ($limit > 0) {
                    $sql .= ' LIMIT ?';
                    $paramsQ[] = $limit;
                    $types[] = \PDO::PARAM_INT;
                }
                $rows = $db->fetchAllAssociative($sql, $paramsQ, $types);
            } else {
                $termo = '%' . $nome . '%';
                $sql = 'SELECT e.id, e.id_usuario, e.nome, e.morada, e.municipio_id, e.categoria_id, e.latitude, e.longitude, e.telefone, e.email, e.qnt_avaliacoes, e.nota,
                        (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal
                        FROM estabelecimentos e
                        WHERE e.nome LIKE ?
                        ORDER BY e.nome ASC';
                $paramsQ = [$termo];
                $types = [\PDO::PARAM_STR];
                if ($limit > 0) {
                    $sql .= ' LIMIT ?';
                    $paramsQ[] = $limit;
                    $types[] = \PDO::PARAM_INT;
                }
                $rows = $db->fetchAllAssociative($sql, $paramsQ, $types);
            }

            $estabelecimentos = array_map(function (array $row) {
                return [
                    'id' => (int) $row['id'],
                    'id_usuario' => $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null,
                    'nome' => $row['nome'],
                    'morada' => $row['morada'],
                    'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
                    'categoria_id' => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude'],
                    'telefone' => $row['telefone'],
                    'email' => $row['email'],
                    'qnt_avaliacoes' => (int) ($row['qnt_avaliacoes'] ?? 0),
                    'nota' => (int) ($row['nota'] ?? 0),
                    'foto_principal' => $row['foto_principal'],
                ];
            }, $rows);

            $payload = ['estabelecimentos' => $estabelecimentos];
            if ($estabelecimentos === []) {
                $payload['message'] = 'Nenhum estabelecimento encontrado';
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/adicionar - Adiciona um novo estabelecimento indicado pelo utilizador autenticado.
     * Body (JSON): nome (obrigatório), morada (obrigatório), categoria_id (opcional), indicacao (opcional, boolean).
     * indicado_por é sempre preenchido com o ID do utilizador autenticado (JWT).
     * indicacao = true: indicação de um sítio (não dono) → id_usuario fica NULL.
     * indicacao = false ou omitido: registar o meu estabelecimento (dono) → id_usuario = user_id do JWT.
     * Requer JWT.
     */
    public function adicionar(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $nome = isset($params['nome']) ? trim((string) $params['nome']) : '';
            $morada = isset($params['morada']) ? trim((string) $params['morada']) : '';
            $categoriaId = isset($params['categoria_id']) ? (int) $params['categoria_id'] : null;
            $indicacao = isset($params['indicacao']) && (
                $params['indicacao'] === true
                || $params['indicacao'] === 'true'
                || $params['indicacao'] === 1
            );

            if ($nome === '') {
                return $this->json($response, ['message' => 'nome é obrigatório'], 400);
            }
            if ($morada === '') {
                return $this->json($response, ['message' => 'morada é obrigatória'], 400);
            }

            if (strlen($nome) > 255) {
                return $this->json($response, ['message' => 'nome deve ter no máximo 255 caracteres'], 400);
            }

            $db = Database::getConnection();

            if ($categoriaId !== null && $categoriaId > 0) {
                $cat = $db->fetchAssociative('SELECT id FROM categorias WHERE id = ?', [$categoriaId], [\PDO::PARAM_INT]);
                if ($cat === false) {
                    return $this->json($response, ['message' => 'categoria_id não encontrado'], 400);
                }
            } else {
                $categoriaId = null;
            }

            if ($indicacao) {
                $db->executeStatement(
                    'INSERT INTO estabelecimentos (nome, morada, categoria_id, indicado_por, id_usuario, qnt_avaliacoes, nota) VALUES (?, ?, ?, ?, NULL, 0, 0)',
                    [$nome, $morada, $categoriaId, $userId],
                    [\PDO::PARAM_STR, \PDO::PARAM_STR, $categoriaId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT, \PDO::PARAM_INT]
                );
                $idUsuario = null;
            } else {
                $db->executeStatement(
                    'INSERT INTO estabelecimentos (nome, morada, categoria_id, indicado_por, id_usuario, qnt_avaliacoes, nota) VALUES (?, ?, ?, ?, ?, 0, 0)',
                    [$nome, $morada, $categoriaId, $userId, $userId],
                    [\PDO::PARAM_STR, \PDO::PARAM_STR, $categoriaId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT, \PDO::PARAM_INT, \PDO::PARAM_INT]
                );
                $idUsuario = $userId;
            }

            $id = (int) $db->lastInsertId();

            return $this->json($response, [
                'message' => 'Estabelecimento adicionado com sucesso',
                'estabelecimento' => [
                    'id' => $id,
                    'nome' => $nome,
                    'morada' => $morada,
                    'categoria_id' => $categoriaId,
                    'indicado_por' => $userId,
                    'id_usuario' => $idUsuario,
                ],
            ], 201);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/criar-completo - Insere um estabelecimento completo com todos os campos.
     * Body (JSON): nome, morada (obrigatórios); categoria_id, municipio_id, latitude, longitude, telefone, email,
     * reservas_pela_app, indicacao, horario_*, acessibilidade, opcoes_servico, pagamentos, estacionamento,
     * comodidades, animais_estimacao, opcoes_menu, bom_para_publico, faixa_preco, descricao.
     * Se indicacao=true → indicado_por=JWT, id_usuario=NULL; caso contrário → indicado_por=JWT, id_usuario=JWT (dono).
     * Requer JWT.
     */
    public function criarCompleto(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $params = $request->getParsedBody();
            if (!\is_array($params)) {
                $params = [];
            }
            if (isset($params['dados']) && \is_string($params['dados'])) {
                $decoded = json_decode($params['dados'], true);
                $params = \is_array($decoded) ? $decoded : $params;
            }
            if (empty($params)) {
                $raw = $request->getBody()->getContents();
                if ($raw !== '') {
                    $decoded = json_decode($raw, true);
                    $params = \is_array($decoded) ? $decoded : [];
                }
            }

            $nome = isset($params['nome']) ? trim((string) $params['nome']) : '';
            $morada = isset($params['morada']) ? trim((string) $params['morada']) : '';
            $errors = [];

            if ($nome === '') {
                $errors['nome'] = 'Nome é obrigatório.';
            } elseif (strlen($nome) > 255) {
                $errors['nome'] = 'O nome não pode ter mais de 255 caracteres.';
            }

            if ($morada === '') {
                $errors['morada'] = 'Morada é obrigatória.';
            }

            $indicacao = isset($params['indicacao']) && (
                $params['indicacao'] === true
                || $params['indicacao'] === 'true'
                || $params['indicacao'] === 1
            );

            $categoriaId = isset($params['categoria_id']) && $params['categoria_id'] !== '' && $params['categoria_id'] !== null
                ? (int) $params['categoria_id'] : null;
            $municipioId = isset($params['municipio_id']) && $params['municipio_id'] !== '' && $params['municipio_id'] !== null
                ? (int) $params['municipio_id'] : null;

            $faixaPreco = null;
            if (isset($params['faixa_preco']) && $params['faixa_preco'] !== '' && $params['faixa_preco'] !== null) {
                $fp = trim((string) $params['faixa_preco']);
                if (!in_array($fp, ['$', '$$', '$$$'], true)) {
                    $errors['faixa_preco'] = 'Faixa de preço deve ser $, $$ ou $$$.';
                } else {
                    $faixaPreco = $fp;
                }
            }

            if (isset($params['telefone']) && $params['telefone'] !== '' && $params['telefone'] !== null) {
                $tel = trim((string) $params['telefone']);
                $digitos = preg_replace('/\D/', '', $tel);
                if (strlen($digitos) < 9) {
                    $errors['telefone'] = 'O telefone deve ter pelo menos 9 dígitos.';
                } elseif (strlen($tel) > 20) {
                    $errors['telefone'] = 'O telefone não pode ter mais de 20 caracteres.';
                }
            }

            if (isset($params['email']) && $params['email'] !== '' && $params['email'] !== null) {
                $emailVal = trim((string) $params['email']);
                if (strlen($emailVal) > 255) {
                    $errors['email'] = 'O e-mail não pode ter mais de 255 caracteres.';
                } elseif (!filter_var($emailVal, FILTER_VALIDATE_EMAIL)) {
                    $errors['email'] = 'Introduza um e-mail válido.';
                }
            }

            $horarioKeys = ['horario_segunda', 'horario_terca', 'horario_quarta', 'horario_quinta', 'horario_sexta', 'horario_sabado', 'horario_domingo', 'horario_feriados'];
            foreach ($horarioKeys as $hk) {
                if (isset($params[$hk]) && $params[$hk] !== '' && $params[$hk] !== null) {
                    $h = trim((string) $params[$hk]);
                    if (!preg_match('/^(Encerrado|Fechado|Closed|(\d{1,2}:\d{2}-\d{1,2}:\d{2})(,\s*\d{1,2}:\d{2}-\d{1,2}:\d{2})*)$/i', $h)) {
                        $errors[$hk] = 'Formato inválido. Use HH:mm-HH:mm ou Encerrado.';
                    }
                }
            }

            if (isset($params['latitude']) && $params['latitude'] !== '' && $params['latitude'] !== null) {
                $lat = filter_var($params['latitude'], FILTER_VALIDATE_FLOAT);
                if ($lat === false || $lat < -90 || $lat > 90) {
                    $errors['latitude'] = 'Latitude deve ser um número entre -90 e 90.';
                }
            }

            if (isset($params['longitude']) && $params['longitude'] !== '' && $params['longitude'] !== null) {
                $lng = filter_var($params['longitude'], FILTER_VALIDATE_FLOAT);
                if ($lng === false || $lng < -180 || $lng > 180) {
                    $errors['longitude'] = 'Longitude deve ser um número entre -180 e 180.';
                }
            }

            if (!empty($errors)) {
                return $this->json($response, [
                    'message' => 'Dados inválidos. Verifique os campos assinalados.',
                    'errors' => $errors,
                ], 400);
            }

            $db = Database::getConnection();

            if ($categoriaId !== null && $categoriaId > 0) {
                $cat = $db->fetchOne('SELECT 1 FROM categorias WHERE id = ?', [$categoriaId], [\PDO::PARAM_INT]);
                if (!$cat) {
                    return $this->json($response, [
                        'message' => 'Categoria não encontrada.',
                        'errors' => ['categoria_id' => 'categoria_id não encontrado'],
                    ], 400);
                }
            } else {
                $categoriaId = null;
            }

            if ($municipioId !== null && $municipioId > 0) {
                $mun = $db->fetchOne('SELECT 1 FROM municipios WHERE id = ?', [$municipioId], [\PDO::PARAM_INT]);
                if (!$mun) {
                    return $this->json($response, [
                        'message' => 'Município não encontrado.',
                        'errors' => ['municipio_id' => 'municipio_id não encontrado'],
                    ], 400);
                }
            } else {
                $municipioId = null;
            }

            $indicadoPor = $userId;
            $idUsuario = $indicacao ? null : $userId;

            $data = [
                'nome' => $nome,
                'morada' => $morada,
                'categoria_id' => $categoriaId,
                'municipio_id' => $municipioId,
                'latitude' => isset($params['latitude']) && $params['latitude'] !== '' && $params['latitude'] !== null
                    ? (float) $params['latitude'] : null,
                'longitude' => isset($params['longitude']) && $params['longitude'] !== '' && $params['longitude'] !== null
                    ? (float) $params['longitude'] : null,
                'telefone' => isset($params['telefone']) && $params['telefone'] !== '' && $params['telefone'] !== null
                    ? substr(trim((string) $params['telefone']), 0, 20) : null,
                'email' => isset($params['email']) && $params['email'] !== '' && $params['email'] !== null
                    ? trim((string) $params['email']) : null,
                'reservas_pela_app' => isset($params['reservas_pela_app']) && $params['reservas_pela_app'] !== '' && $params['reservas_pela_app'] !== null
                    ? trim((string) $params['reservas_pela_app']) : null,
                'indicado_por' => $indicadoPor,
                'id_usuario' => $idUsuario,
                'qnt_avaliacoes' => 0,
                'nota' => 0,
                'horario_segunda' => isset($params['horario_segunda']) && $params['horario_segunda'] !== '' && $params['horario_segunda'] !== null ? trim((string) $params['horario_segunda']) : null,
                'horario_terca' => isset($params['horario_terca']) && $params['horario_terca'] !== '' && $params['horario_terca'] !== null ? trim((string) $params['horario_terca']) : null,
                'horario_quarta' => isset($params['horario_quarta']) && $params['horario_quarta'] !== '' && $params['horario_quarta'] !== null ? trim((string) $params['horario_quarta']) : null,
                'horario_quinta' => isset($params['horario_quinta']) && $params['horario_quinta'] !== '' && $params['horario_quinta'] !== null ? trim((string) $params['horario_quinta']) : null,
                'horario_sexta' => isset($params['horario_sexta']) && $params['horario_sexta'] !== '' && $params['horario_sexta'] !== null ? trim((string) $params['horario_sexta']) : null,
                'horario_sabado' => isset($params['horario_sabado']) && $params['horario_sabado'] !== '' && $params['horario_sabado'] !== null ? trim((string) $params['horario_sabado']) : null,
                'horario_domingo' => isset($params['horario_domingo']) && $params['horario_domingo'] !== '' && $params['horario_domingo'] !== null ? trim((string) $params['horario_domingo']) : null,
                'horario_feriados' => isset($params['horario_feriados']) && $params['horario_feriados'] !== '' && $params['horario_feriados'] !== null ? trim((string) $params['horario_feriados']) : null,
                'acessibilidade' => isset($params['acessibilidade']) && $params['acessibilidade'] !== '' && $params['acessibilidade'] !== null ? trim((string) $params['acessibilidade']) : null,
                'opcoes_servico' => isset($params['opcoes_servico']) && $params['opcoes_servico'] !== '' && $params['opcoes_servico'] !== null ? trim((string) $params['opcoes_servico']) : null,
                'pagamentos' => isset($params['pagamentos']) && $params['pagamentos'] !== '' && $params['pagamentos'] !== null ? trim((string) $params['pagamentos']) : null,
                'estacionamento' => isset($params['estacionamento']) && $params['estacionamento'] !== '' && $params['estacionamento'] !== null ? trim((string) $params['estacionamento']) : null,
                'comodidades' => isset($params['comodidades']) && $params['comodidades'] !== '' && $params['comodidades'] !== null ? trim((string) $params['comodidades']) : null,
                'animais_estimacao' => isset($params['animais_estimacao']) && $params['animais_estimacao'] !== '' && $params['animais_estimacao'] !== null ? trim((string) $params['animais_estimacao']) : null,
                'opcoes_menu' => isset($params['opcoes_menu']) && $params['opcoes_menu'] !== '' && $params['opcoes_menu'] !== null ? trim((string) $params['opcoes_menu']) : null,
                'bom_para_publico' => isset($params['bom_para_publico']) && $params['bom_para_publico'] !== '' && $params['bom_para_publico'] !== null ? trim((string) $params['bom_para_publico']) : null,
                'faixa_preco' => $faixaPreco,
                'descricao' => isset($params['descricao']) && $params['descricao'] !== '' && $params['descricao'] !== null ? trim((string) $params['descricao']) : null,
            ];

            $typeFor = static function ($v) {
                return $v === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR;
            };
            try {
                $db->insert('estabelecimentos', $data, [
                    'nome' => \PDO::PARAM_STR,
                    'morada' => \PDO::PARAM_STR,
                    'categoria_id' => $categoriaId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT,
                    'municipio_id' => $municipioId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT,
                    'latitude' => \PDO::PARAM_STR,
                    'longitude' => \PDO::PARAM_STR,
                    'telefone' => $typeFor($data['telefone']),
                    'email' => $typeFor($data['email']),
                    'reservas_pela_app' => $typeFor($data['reservas_pela_app']),
                    'indicado_por' => \PDO::PARAM_INT,
                    'id_usuario' => $idUsuario === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT,
                    'qnt_avaliacoes' => \PDO::PARAM_INT,
                    'nota' => \PDO::PARAM_STR,
                    'horario_segunda' => $typeFor($data['horario_segunda']),
                    'horario_terca' => $typeFor($data['horario_terca']),
                    'horario_quarta' => $typeFor($data['horario_quarta']),
                    'horario_quinta' => $typeFor($data['horario_quinta']),
                    'horario_sexta' => $typeFor($data['horario_sexta']),
                    'horario_sabado' => $typeFor($data['horario_sabado']),
                    'horario_domingo' => $typeFor($data['horario_domingo']),
                    'horario_feriados' => $typeFor($data['horario_feriados']),
                    'acessibilidade' => $typeFor($data['acessibilidade']),
                    'opcoes_servico' => $typeFor($data['opcoes_servico']),
                    'pagamentos' => $typeFor($data['pagamentos']),
                    'estacionamento' => $typeFor($data['estacionamento']),
                    'comodidades' => $typeFor($data['comodidades']),
                    'animais_estimacao' => $typeFor($data['animais_estimacao']),
                    'opcoes_menu' => $typeFor($data['opcoes_menu']),
                    'bom_para_publico' => $typeFor($data['bom_para_publico']),
                    'faixa_preco' => $data['faixa_preco'] === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR,
                    'descricao' => $typeFor($data['descricao']),
                ]);
            } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException $e) {
                return $this->json($response, [
                    'message' => 'Nome já existe.',
                    'errors' => ['nome' => 'Já existe um estabelecimento com este nome.'],
                ], 409);
            }

            $id = (int) $db->lastInsertId();

            $fotosInseridas = $this->processarFotosCriarCompleto($request, $id, $db);
            $estabelecimentoFotos = array_map(static fn ($f) => ['id' => $f['id'], 'tipo_foto' => $f['tipo_foto'], 'link' => $f['link']], $fotosInseridas);

            $estabelecimento = [
                'id' => $id,
                'nome' => $nome,
                'morada' => $morada,
                'categoria_id' => $categoriaId,
                'municipio_id' => $municipioId,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'telefone' => $data['telefone'],
                'email' => $data['email'],
                'reservas_pela_app' => $data['reservas_pela_app'],
                'horario_segunda' => $data['horario_segunda'],
                'horario_terca' => $data['horario_terca'],
                'horario_quarta' => $data['horario_quarta'],
                'horario_quinta' => $data['horario_quinta'],
                'horario_sexta' => $data['horario_sexta'],
                'horario_sabado' => $data['horario_sabado'],
                'horario_domingo' => $data['horario_domingo'],
                'horario_feriados' => $data['horario_feriados'],
                'acessibilidade' => $data['acessibilidade'],
                'opcoes_servico' => $data['opcoes_servico'],
                'pagamentos' => $data['pagamentos'],
                'estacionamento' => $data['estacionamento'],
                'comodidades' => $data['comodidades'],
                'animais_estimacao' => $data['animais_estimacao'],
                'opcoes_menu' => $data['opcoes_menu'],
                'bom_para_publico' => $data['bom_para_publico'],
                'faixa_preco' => $faixaPreco,
                'descricao' => $data['descricao'],
                'indicado_por' => $indicadoPor,
                'id_usuario' => $idUsuario,
                'qnt_avaliacoes' => 0,
                'nota' => 0,
                'fotos' => $estabelecimentoFotos,
            ];

            return $this->json($response, [
                'message' => 'Estabelecimento criado com sucesso',
                'estabelecimento' => $estabelecimento,
            ], 201);
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException $e) {
            return $this->json($response, [
                'message' => 'Nome já existe.',
                'errors' => ['nome' => 'Já existe um estabelecimento com este nome.'],
            ], 409);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, [
                'message' => $e->getMessage(),
                'errors' => ['_general' => $e->getMessage()],
            ], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/sugestoes - Devolve 18 estabelecimentos aleatórios dos municípios
     * das preferências do utilizador (municipios_frequentes + municipios_interesse), com distribuição
     * equilibrada entre municípios e agrupados em 3 blocos de 6. Requer JWT.
     */
    public function sugestoes(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $payload = $this->sugestoesService->getSugestoes($userId);

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/buscar-por-morada - Busca estabelecimentos por morada/nome e categoria.
     * Sem filtro por municípios (diferente de search-places). Requer JWT.
     * Body (JSON): morada_query (obrigatório), categoria_id (obrigatório), limit (opcional, default 20, max 100).
     */
    public function buscarPorMorada(Request $request, Response $response): Response
    {
        try {
            $params = $request->getParsedBody() ?? [];
            $moradaQuery = isset($params['morada_query']) ? trim((string) $params['morada_query']) : '';
            $categoriaId = isset($params['categoria_id']) ? (int) $params['categoria_id'] : 0;
            $limit = isset($params['limit']) ? (int) $params['limit'] : 20;

            if ($moradaQuery === '') {
                return $this->json($response, ['message' => 'morada_query é obrigatória'], 400);
            }
            if ($categoriaId <= 0) {
                return $this->json($response, ['message' => 'categoria_id é obrigatório e deve ser um ID válido'], 400);
            }

            if ($limit < 1) {
                $limit = 20;
            }
            if ($limit > 100) {
                $limit = 100;
            }

            $db = Database::getConnection();

            $cat = $db->fetchAssociative('SELECT id FROM categorias WHERE id = ?', [$categoriaId], [\PDO::PARAM_INT]);
            if ($cat === false) {
                return $this->json($response, ['message' => 'categoria_id não encontrado'], 400);
            }

            $termo = $moradaQuery . '%';
            $sql = 'SELECT e.id, e.id_usuario, e.nome, e.morada, e.municipio_id, e.categoria_id, e.latitude, e.longitude, e.telefone, e.email, e.qnt_avaliacoes, e.nota,
                    (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal
                    FROM estabelecimentos e
                    WHERE e.categoria_id = ? AND (e.nome LIKE ? OR e.morada LIKE ?)
                    ORDER BY e.nome ASC
                    LIMIT ?';
            $rows = $db->fetchAllAssociative($sql, [$categoriaId, $termo, $termo, $limit], [
                \PDO::PARAM_INT,
                \PDO::PARAM_STR,
                \PDO::PARAM_STR,
                \PDO::PARAM_INT,
            ]);

            $estabelecimentos = array_map(function (array $row) {
                return [
                    'id' => (int) $row['id'],
                    'id_usuario' => $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null,
                    'nome' => $row['nome'],
                    'morada' => $row['morada'],
                    'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
                    'categoria_id' => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude'],
                    'telefone' => $row['telefone'],
                    'email' => $row['email'],
                    'qnt_avaliacoes' => (int) ($row['qnt_avaliacoes'] ?? 0),
                    'nota' => (int) ($row['nota'] ?? 0),
                    'foto_principal' => $row['foto_principal'],
                ];
            }, $rows);

            $payload = ['estabelecimentos' => $estabelecimentos];
            if ($estabelecimentos === []) {
                $payload['message'] = 'Nenhum estabelecimento encontrado';
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/mais-proximos - Retorna os N estabelecimentos mais próximos
     * de um ponto (latitude, longitude), usando a fórmula de Haversine. Distância em km.
     * Body (JSON): latitude (obrigatório), longitude (obrigatório), limit (opcional, default 5),
     * restringir (opcional, bool): se true, só devolve estabelecimentos dentro do raio; raio_km (opcional, default 10 quando restringir=true).
     */
    public function getMaisProximos(Request $request, Response $response): Response
    {
        try {
            $params = $request->getParsedBody() ?? [];
            if (!isset($params['latitude']) || !is_numeric($params['latitude'])) {
                return $this->json($response, ['message' => 'latitude é obrigatória e deve ser um número'], 400);
            }
            if (!isset($params['longitude']) || !is_numeric($params['longitude'])) {
                return $this->json($response, ['message' => 'longitude é obrigatória e deve ser um número'], 400);
            }

            $latitude = (float) $params['latitude'];
            $longitude = (float) $params['longitude'];
            $limit = isset($params['limit']) ? (int) $params['limit'] : 5;
            $restringir = !empty($params['restringir']);
            $raioKm = null;
            if ($restringir) {
                $raioKm = isset($params['raio_km']) && is_numeric($params['raio_km']) ? (float) $params['raio_km'] : 10.0;
                if ($raioKm <= 0) {
                    $raioKm = 10.0;
                }
                if ($raioKm > 500) {
                    $raioKm = 500.0;
                }
            }

            if ($latitude < -90 || $latitude > 90) {
                return $this->json($response, ['message' => 'latitude deve estar entre -90 e 90'], 400);
            }
            if ($longitude < -180 || $longitude > 180) {
                return $this->json($response, ['message' => 'longitude deve estar entre -180 e 180'], 400);
            }

            if ($limit < 1 || $limit > 50) {
                $limit = 5;
            }

            $estabelecimentos = $this->onboardingService->getEstabelecimentosMaisProximos(
                $latitude,
                $longitude,
                $limit,
                $raioKm
            );

            return $this->json($response, ['estabelecimentos' => $estabelecimentos], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/busca_mapa_filtro - Lista estabelecimentos com filtros ou por termo no nome.
     * Se termo for enviado: ignora filtros, busca nome LIKE %termo%, usa latitude, longitude e tipo_mapa; ordena por distância ou nome; até 100.
     * Sem termo: por defeito só localização → 5 mais próximos; filtros: aberto_agora, aceita_reserva, com_beneficios; comodidades; categoria; regiao.
     * Body: latitude, longitude, termo (opcional), tipo_mapa (normal | underground), filtros.
     * Resposta inclui aberto_agora (horário Portugal) e distancia_km.
     */
    public function buscaMapaFiltro(Request $request, Response $response): Response
    {
        try {
            $params = $request->getParsedBody() ?? [];
            $tipoMapa = isset($params['tipo_mapa']) ? mb_strtolower(trim((string) $params['tipo_mapa']), 'UTF-8') : 'normal';
            if ($tipoMapa !== 'underground') {
                $tipoMapa = 'normal';
            }
            $restringir = !empty($params['restringir']);
            $raioKm = null;
            if ($restringir) {
                $raioKm = isset($params['raio_km']) && is_numeric($params['raio_km']) ? (float) $params['raio_km'] : 10.0;
                if ($raioKm <= 0) {
                    $raioKm = 10.0;
                }
                if ($raioKm > 500) {
                    $raioKm = 500.0;
                }
            }
            $body = [
                'latitude' => isset($params['latitude']) && is_numeric($params['latitude']) ? (float) $params['latitude'] : null,
                'longitude' => isset($params['longitude']) && is_numeric($params['longitude']) ? (float) $params['longitude'] : null,
                'termo' => isset($params['termo']) ? trim((string) $params['termo']) : '',
                'filtros' => isset($params['filtros']) && is_array($params['filtros']) ? $params['filtros'] : [],
                'tipo_mapa' => $tipoMapa,
                'restringir' => $restringir,
                'raio_km' => $raioKm,
            ];

            $estabelecimentos = $this->buscaMapaFiltroService->buscar($body);

            $payload = ['estabelecimentos' => $estabelecimentos];
            if ($estabelecimentos === []) {
                $payload['message'] = 'Nenhum estabelecimento encontrado';
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/favorito - Adiciona ou remove um estabelecimento dos favoritos do utilizador.
     * Body (JSON): estabelecimento_id (int, obrigatório), acao (string: "favoritar" | "remover").
     * O utilizador é identificado pelo JWT. Requer JWT.
     */
    public function toggleFavorito(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $estabelecimentoId = isset($params['estabelecimento_id']) ? (int) $params['estabelecimento_id'] : 0;
            $acao = isset($params['acao']) ? trim((string) $params['acao']) : '';

            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'estabelecimento_id é obrigatório e deve ser um número positivo'], 400);
            }
            if ($acao !== 'favoritar' && $acao !== 'remover') {
                return $this->json($response, ['message' => 'acao deve ser "favoritar" ou "remover"'], 400);
            }

            $db = Database::getConnection();

            // Verificar se o estabelecimento existe
            $existe = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ?',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );
            if (!$existe) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }

            if ($acao === 'favoritar') {
                try {
                    $db->insert('favoritos', [
                        'usuario_id' => $userId,
                        'estabelecimento_id' => $estabelecimentoId,
                    ], ['usuario_id' => \PDO::PARAM_INT, 'estabelecimento_id' => \PDO::PARAM_INT]);
                } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException $e) {
                    // Já está nos favoritos
                }
                $abertoAgora = $this->buscaMapaFiltroService->estaAbertoAgoraParaEstabelecimento($estabelecimentoId);
                return $this->json($response, [
                    'message' => 'Estabelecimento adicionado aos favoritos',
                    'favoritado' => true,
                    'estabelecimento_id' => $estabelecimentoId,
                    'aberto_agora' => $abertoAgora,
                ], 200);
            }

            $db->delete('favoritos', [
                'usuario_id' => $userId,
                'estabelecimento_id' => $estabelecimentoId,
            ], ['usuario_id' => \PDO::PARAM_INT, 'estabelecimento_id' => \PDO::PARAM_INT]);

            $abertoAgora = $this->buscaMapaFiltroService->estaAbertoAgoraParaEstabelecimento($estabelecimentoId);
            return $this->json($response, [
                'message' => 'Estabelecimento removido dos favoritos',
                'favoritado' => false,
                'estabelecimento_id' => $estabelecimentoId,
                'aberto_agora' => $abertoAgora,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/busca_favoritos_filtro - Lista estabelecimentos favoritos do utilizador com filtros.
     * Mesma lógica que busca_mapa_filtro (aberto agora, reserva, benefícios, comodidades, categoria, região).
     * Sem limite: devolve todos os favoritos que cumprirem os filtros. Requer JWT.
     */
    public function buscaFavoritosFiltro(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $restringir = !empty($params['restringir']);
            $raioKm = null;
            if ($restringir) {
                $raioKm = isset($params['raio_km']) && is_numeric($params['raio_km']) ? (float) $params['raio_km'] : 10.0;
                if ($raioKm <= 0) {
                    $raioKm = 10.0;
                }
                if ($raioKm > 500) {
                    $raioKm = 500.0;
                }
            }
            $body = [
                'latitude' => isset($params['latitude']) && is_numeric($params['latitude']) ? (float) $params['latitude'] : null,
                'longitude' => isset($params['longitude']) && is_numeric($params['longitude']) ? (float) $params['longitude'] : null,
                'filtros' => isset($params['filtros']) && is_array($params['filtros']) ? $params['filtros'] : [],
                'restringir' => $restringir,
                'raio_km' => $raioKm,
            ];

            $estabelecimentos = $this->buscaFavoritosFiltroService->buscar($userId, $body);

            $payload = ['estabelecimentos' => $estabelecimentos];
            if ($estabelecimentos === []) {
                $payload['message'] = 'Nenhum estabelecimento favorito encontrado';
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/meus - Lista estabelecimentos em que o utilizador logado é o gerente (id_usuario).
     * Devolve id, nome, morada e foto_principal (de fotos_estabelecimento com tipo_foto = 'principal'). Requer JWT.
     */
    public function meus(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, [
                    'estabelecimentos' => [],
                    'message' => 'Nenhum estabelecimento associado',
                ], 200);
            }

            $db = Database::getConnection();
            $rows = $db->fetchAllAssociative(
                 'SELECT e.id, e.nome, e.morada,
                 (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal
                 FROM estabelecimentos e
                 WHERE e.id_usuario = ?
                 ORDER BY e.nome ASC',
                [$userId],
                [\PDO::PARAM_INT]
            );

            $estabelecimentos = array_map(function (array $row) {
                return [
                    'id' => (int) $row['id'],
                    'nome' => (string) ($row['nome'] ?? ''),
                    'morada' => $row['morada'] !== null ? (string) $row['morada'] : null,
                    'foto_principal' => $row['foto_principal'] !== null ? trim((string) $row['foto_principal']) : null,
                ];
            }, $rows);

            $payload = ['estabelecimentos' => $estabelecimentos];
            if ($estabelecimentos === []) {
                $payload['message'] = 'Nenhum estabelecimento associado';
            }

            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/{id}/gerente - Verifica se o estabelecimento já tem gerente (id_usuario).
     * Retorna id_usuario e tem_gerente (true/false).
     */
    public function verificarGerente(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if (!$row) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }

            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            $temGerente = $idUsuario !== null;

            return $this->json($response, [
                'estabelecimento_id' => $id,
                'id_usuario' => $idUsuario,
                'tem_gerente' => $temGerente,
                'message' => $temGerente ? 'Estabelecimento já tem gerente' : 'Estabelecimento sem gerente',
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/estabelecimentos/{id}/gerente - Atribui um cliente (usuario_id) como gerente do estabelecimento.
     * Popula o campo id_usuario na tabela estabelecimentos. Requer JWT.
     * Body (JSON): usuario_id (int, obrigatório).
     */
    public function atribuirGerente(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $body = $request->getParsedBody() ?? [];
            $usuarioId = isset($body['usuario_id']) ? (int) $body['usuario_id'] : 0;
            if ($usuarioId <= 0) {
                return $this->json($response, ['message' => 'usuario_id é obrigatório e deve ser um número positivo'], 400);
            }

            $db = Database::getConnection();

            $existeEstabelecimento = $db->fetchOne('SELECT 1 FROM estabelecimentos WHERE id = ?', [$id], [\PDO::PARAM_INT]);
            if (!$existeEstabelecimento) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }

            $existeUsuario = $db->fetchOne('SELECT 1 FROM usuarios WHERE id = ?', [$usuarioId], [\PDO::PARAM_INT]);
            if (!$existeUsuario) {
                return $this->json($response, ['message' => 'Utilizador (cliente) não encontrado'], 404);
            }

            $db->update('estabelecimentos', ['id_usuario' => $usuarioId], ['id' => $id], ['id_usuario' => \PDO::PARAM_INT, 'id' => \PDO::PARAM_INT]);

            return $this->json($response, [
                'message' => 'Gerente atribuído com sucesso',
                'estabelecimento_id' => $id,
                'id_usuario' => $usuarioId,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/estabelecimentos/{id} - Atualização parcial do estabelecimento.
     * Apenas o utilizador associado (id_usuario) pode atualizar.
     * Body (JSON): nome, morada, email, telefone, categoria_id, horario_segunda ... horario_feriados,
     * acessibilidade, opcoes_servico, pagamentos, estacionamento, comodidades, animais_estimacao, opcoes_menu, descricao, faixa_preco.
     * Requer JWT.
     */
    public function atualizar(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $db = Database::getConnection();
            $podeEditar = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ? AND id_usuario = ?',
                [$id, $userId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if (!$podeEditar) {
                return $this->json($response, ['message' => 'Sem permissão para editar este estabelecimento'], 403);
            }

            $body = $request->getParsedBody() ?? [];

            // Campos de comodidades (acessibilidade, opcoes_servico, etc.): convenção CSV — valores separados por vírgula (ex.: "wc,elevador,entrada").
            $allowed = [
                'nome' => \PDO::PARAM_STR,
                'morada' => \PDO::PARAM_STR,
                'email' => \PDO::PARAM_STR,
                'telefone' => \PDO::PARAM_STR,
                'categoria_id' => \PDO::PARAM_INT,
                'horario_segunda' => \PDO::PARAM_STR,
                'horario_terca' => \PDO::PARAM_STR,
                'horario_quarta' => \PDO::PARAM_STR,
                'horario_quinta' => \PDO::PARAM_STR,
                'horario_sexta' => \PDO::PARAM_STR,
                'horario_sabado' => \PDO::PARAM_STR,
                'horario_domingo' => \PDO::PARAM_STR,
                'horario_feriados' => \PDO::PARAM_STR,
                'acessibilidade' => \PDO::PARAM_STR,
                'opcoes_servico' => \PDO::PARAM_STR,
                'pagamentos' => \PDO::PARAM_STR,
                'estacionamento' => \PDO::PARAM_STR,
                'comodidades' => \PDO::PARAM_STR,
                'animais_estimacao' => \PDO::PARAM_STR,
                'opcoes_menu' => \PDO::PARAM_STR,
                'descricao' => \PDO::PARAM_STR,
                'faixa_preco' => \PDO::PARAM_STR,
            ];

            $sets = [];
            $params = [];
            $types = [];
            foreach ($allowed as $key => $paramType) {
                if (!array_key_exists($key, $body)) {
                    continue;
                }
                $val = $body[$key];
                if ($paramType === \PDO::PARAM_INT) {
                    $val = $val === null || $val === '' ? null : (int) $val;
                } else {
                    $val = $val === null ? null : (string) $val;
                }
                $sets[] = "`{$key}` = ?";
                $params[] = $val;
                $types[] = $paramType;
            }

            if ($sets === []) {
                return $this->json($response, ['message' => 'Nenhum campo editável enviado', 'updated' => false], 200);
            }

            $params[] = $id;
            $types[] = \PDO::PARAM_INT;
            $sql = 'UPDATE estabelecimentos SET ' . implode(', ', $sets) . ' WHERE id = ?';
            $db->executeStatement($sql, $params, $types);

            return $this->json($response, ['message' => 'Estabelecimento atualizado', 'updated' => true], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/{id}/fotos - Enviar ou atualizar fotos do estabelecimento (apenas gerente).
     * Body: multipart/form-data com foto_principal, foto_interior, foto_exterior, foto_cardapio, foto_pratos_bebidas, foto_clientes.
     * Aceita vários ficheiros por campo. Apenas foto_principal substitui a existente; os outros tipos sempre adicionam.
     * Requer JWT.
     */
    public function enviarFotos(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, nome, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para editar este estabelecimento'], 403);
            }

            $uploadedFiles = $request->getUploadedFiles();
            if (empty($uploadedFiles)) {
                return $this->json($response, ['message' => 'É necessário enviar pelo menos uma foto'], 400);
            }

            $processadas = $this->processarFotosEdicao($request, $id, $db);
            if ($processadas === 0) {
                return $this->json($response, [
                    'message' => 'Nenhum ficheiro válido. Use JPG, PNG, GIF ou WEBP, máx. 5 MB por ficheiro.',
                ], 400);
            }

            $fotosRows = $db->fetchAllAssociative(
                'SELECT id, tipo_foto, link FROM fotos_estabelecimento WHERE estabelecimento_id = ? ORDER BY id ASC',
                [$id],
                [\PDO::PARAM_INT]
            );
            $fotos = array_map(static fn ($f) => [
                'id' => (int) $f['id'],
                'tipo_foto' => (string) $f['tipo_foto'],
                'link' => (string) $f['link'],
            ], $fotosRows);

            $estabelecimento = [
                'id' => (int) $row['id'],
                'nome' => (string) $row['nome'],
                'fotos' => $fotos,
            ];

            return $this->json($response, [
                'message' => 'Fotos atualizadas',
                'estabelecimento' => $estabelecimento,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/posts-favoritos - Lista posts dos estabelecimentos favoritos do utilizador, ordenados pelos mais recentes.
     * Apenas estabelecimentos que o utilizador tem nos favoritos. Requer JWT.
     */
    public function postsFavoritos(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $db = Database::getConnection();
            $postsLista = [];
            try {
                $postsRows = $db->fetchAllAssociative(
                    'SELECT p.id, p.estabelecimento_id, p.tipo, p.descricao, p.titulo, p.imagem_url_1, p.avatar_url, p.categoria, p.hashtags, p.promocao_validade, p.promocao_limite, p.promocao_codigo, e.nome AS estabelecimento_nome,
                     (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = p.estabelecimento_id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto_principal
                     FROM posts_estabelecimento p
                     INNER JOIN favoritos f ON f.estabelecimento_id = p.estabelecimento_id AND f.usuario_id = ?
                     INNER JOIN estabelecimentos e ON e.id = p.estabelecimento_id
                     ORDER BY p.id DESC',
                    [$userId],
                    [\PDO::PARAM_INT]
                );
                foreach ($postsRows as $p) {
                    $id = (int) $p['estabelecimento_id'];
                    $fotoPrincipal = trim((string) ($p['foto_principal'] ?? ''));
                    $avatarPost = trim((string) ($p['avatar_url'] ?? ''));
                    $post = [
                        'id' => 'estab_' . $id . '_post' . $p['id'],
                        'nome' => (string) ($p['estabelecimento_nome'] ?? ''),
                        'desc' => (string) ($p['descricao'] ?? ''),
                        'titulo' => (string) ($p['titulo'] ?? ''),
                        'avatar' => $fotoPrincipal,
                        'tipo' => (int) ($p['tipo'] ?? 1),
                        'categoria' => (string) ($p['categoria'] ?? 'todas'),
                    ];
                    if ($avatarPost !== '') {
                        $post['post_foto'] = $avatarPost;
                    }
                    if (!empty(trim((string) ($p['imagem_url_1'] ?? '')))) {
                        $post['img'] = trim((string) $p['imagem_url_1']);
                    }
                    if (!empty(trim((string) ($p['hashtags'] ?? '')))) {
                        $post['hashtags'] = array_map('trim', explode(',', (string) $p['hashtags']));
                    }
                    if ($p['promocao_validade'] !== null || $p['promocao_limite'] !== null || $p['promocao_codigo'] !== null) {
                        $post['promocao'] = [
                            'validade' => (string) ($p['promocao_validade'] ?? ''),
                            'limite' => (string) ($p['promocao_limite'] ?? ''),
                            'codigo' => (string) ($p['promocao_codigo'] ?? ''),
                        ];
                    }
                    $postsLista[] = $post;
                }
            } catch (\Throwable $e) {
                // Tabela posts_estabelecimento pode não existir
            }

            $payload = ['posts' => $postsLista];
            if ($postsLista === []) {
                $payload['message'] = 'Nenhum post nos estabelecimentos favoritos';
            }
            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/{id}/posts - Lista posts do estabelecimento (apenas utilizador associado id_usuario). Requer JWT.
     * Devolve 403 se o utilizador não for gerente do estabelecimento; 200 com lista vazia se não houver posts.
     */
    public function listarPostsPorEstabelecimento(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['posts' => [], 'message' => 'Nenhum post'], 200);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, nome, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para ver os posts deste estabelecimento'], 403);
            }

            $fotoPrincipal = null;
            $fotoRow = $db->fetchAssociative(
                'SELECT link FROM fotos_estabelecimento WHERE estabelecimento_id = ? AND tipo_foto = ? LIMIT 1',
                [$id, 'principal'],
                [\PDO::PARAM_INT, \PDO::PARAM_STR]
            );
            if ($fotoRow !== false && !empty(trim((string) ($fotoRow['link'] ?? '')))) {
                $fotoPrincipal = trim((string) $fotoRow['link']);
            }

            $postsLista = [];
            try {
                $postsRows = $db->fetchAllAssociative(
                    'SELECT id, tipo, descricao, titulo, imagem_url_1, imagem_url_2, imagem_url_3, imagem_url_4, imagem_url_5, avatar_url, categoria, hashtags, promocao_validade, promocao_limite, promocao_codigo, created_at, updated_at
                     FROM posts_estabelecimento WHERE estabelecimento_id = ? ORDER BY ordem ASC, id ASC',
                    [$id],
                    [\PDO::PARAM_INT]
                );
                $nomeEstab = (string) ($row['nome'] ?? '');
                foreach ($postsRows as $p) {
                    $avatarPost = trim((string) ($p['avatar_url'] ?? ''));
                    $descricao = (string) ($p['descricao'] ?? '');
                    $img1 = !empty(trim((string) ($p['imagem_url_1'] ?? ''))) ? trim((string) $p['imagem_url_1']) : null;
                    $createdAt = isset($p['created_at']) && $p['created_at'] !== null
                        ? (date('c', strtotime($p['created_at'])) ?: $p['created_at'])
                        : null;
                    $updatedAt = isset($p['updated_at']) && $p['updated_at'] !== null
                        ? (date('c', strtotime($p['updated_at'])) ?: $p['updated_at'])
                        : null;

                    $post = [
                        'id' => 'estab_' . $id . '_post' . $p['id'],
                        'id_estabelecimento' => $id,
                        'post_id' => (int) $p['id'],
                        'nome' => $nomeEstab,
                        'estabelecimento_nome' => $nomeEstab,
                        'desc' => $descricao,
                        'descricao' => $descricao,
                        'titulo' => (string) ($p['titulo'] ?? ''),
                        'avatar' => $fotoPrincipal ?? '',
                        'avatar_url' => $fotoPrincipal ?? '',
                        'tipo' => (int) ($p['tipo'] ?? 1),
                        'categoria' => (string) ($p['categoria'] ?? 'todas'),
                        'created_at' => $createdAt,
                        'updated_at' => $updatedAt,
                    ];
                    if ($avatarPost !== '') {
                        $post['post_foto'] = $avatarPost;
                    }
                    $post['imagem_url_1'] = $img1 ?? '';
                    if ($img1 !== null) {
                        $post['img'] = $img1;
                    }
                    $imagens = array_filter(array_map('trim', [
                        $p['imagem_url_1'] ?? '',
                        $p['imagem_url_2'] ?? '',
                        $p['imagem_url_3'] ?? '',
                        $p['imagem_url_4'] ?? '',
                        $p['imagem_url_5'] ?? '',
                    ]));
                    if ($imagens !== []) {
                        $post['imagens'] = array_values($imagens);
                    }
                    if (!empty(trim((string) ($p['hashtags'] ?? '')))) {
                        $post['hashtags'] = array_map('trim', explode(',', (string) $p['hashtags']));
                    }
                    if ($p['promocao_validade'] !== null || $p['promocao_limite'] !== null || $p['promocao_codigo'] !== null) {
                        $post['promocao'] = [
                            'validade' => (string) ($p['promocao_validade'] ?? ''),
                            'limite' => (string) ($p['promocao_limite'] ?? ''),
                            'codigo' => (string) ($p['promocao_codigo'] ?? ''),
                        ];
                    }
                    $postsLista[] = $post;
                }
            } catch (\Throwable $e) {
                // Tabela posts_estabelecimento pode não existir
            }

            $payload = ['posts' => $postsLista];
            if ($postsLista === []) {
                $payload['message'] = 'Nenhum post neste estabelecimento';
            }
            return $this->json($response, $payload, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * DELETE /api/v1/estabelecimentos/{id}/posts/{postId} - Elimina um post do estabelecimento (apenas gerente). Requer JWT.
     */
    public function eliminarPost(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            $postId = isset($args['postId']) ? (int) $args['postId'] : 0;
            if ($id <= 0 || $postId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento e do post são obrigatórios'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Sem permissão para eliminar este post'], 403);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para eliminar posts deste estabelecimento'], 403);
            }

            $postRow = $db->fetchAssociative(
                'SELECT id FROM posts_estabelecimento WHERE id = ? AND estabelecimento_id = ?',
                [$postId, $id],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if ($postRow === false) {
                return $this->json($response, ['message' => 'Post não encontrado'], 404);
            }

            $db->delete('posts_estabelecimento', ['id' => $postId], ['id' => \PDO::PARAM_INT]);

            return $this->json($response, ['message' => 'Post eliminado com sucesso'], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/{id}/posts/upload-image - Upload de uma imagem para usar num post.
     * Body: multipart/form-data com campo "imagem" (um ficheiro). JPG, PNG, GIF, WEBP, máx. 5 MB.
     * Resposta: { "url": "https://..." }. Apenas gerente do estabelecimento. Requer JWT.
     */
    public function uploadImagemPost(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para enviar imagens de post neste estabelecimento'], 403);
            }

            $uploadedFiles = $request->getUploadedFiles();
            $file = $uploadedFiles['imagem'] ?? null;
            if (!$file instanceof \Psr\Http\Message\UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
                return $this->json($response, [
                    'message' => 'É necessário enviar um ficheiro no campo "imagem". Use JPG, PNG, GIF ou WEBP, máx. 5 MB.',
                ], 400);
            }

            $extPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $maxBytes = 5 * 1024 * 1024;
            $clientName = $file->getClientFilename() ?? 'image';
            $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION)) ?: 'jpg';
            if (!in_array($ext, $extPermitidas, true)) {
                return $this->json($response, ['message' => 'Formato não permitido. Use JPG, PNG, GIF ou WEBP.'], 400);
            }
            $stream = $file->getStream();
            $size = $stream->getSize();
            if ($size !== null && $size > $maxBytes) {
                return $this->json($response, ['message' => 'Ficheiro demasiado grande. Máximo 5 MB.'], 400);
            }

            $config = \PpaCarris\Api\Config\App::getConfig();
            $baseUrl = rtrim($config['app']['url'] ?? '', '/');
            $basePath = trim((string) \PpaCarris\Api\Config\App::env('APP_BASE_PATH', ''), '/');
            $pathPrefix = $basePath !== '' ? $basePath . '/' : '';
            $storageDir = dirname(__DIR__, 2) . '/storage/uploads/post_imagem/' . $id;
            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0755, true);
            }
            $hash = bin2hex(random_bytes(8));
            $filename = $hash . '.' . $ext;
            $path = $storageDir . '/' . $filename;
            try {
                $file->moveTo($path);
            } catch (\Throwable $e) {
                return $this->json($response, ['message' => 'Erro ao guardar o ficheiro.'], 500);
            }
            $url = $baseUrl . '/' . $pathPrefix . 'foto_post/' . $id . '/' . $filename;

            return $this->json($response, ['url' => $url], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/{id}/posts - Cria um post no estabelecimento (apenas gerente). Requer JWT.
     * Body: descricao (obrigatório), titulo (opcional), tipo, categoria, hashtags, imagem_url_1..5, promocao_validade, promocao_limite, promocao_codigo.
     */
    public function criarPost(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            if ($id <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Sem permissão para criar posts neste estabelecimento'], 403);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, nome, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para criar posts neste estabelecimento'], 403);
            }

            $body = $request->getParsedBody() ?? [];
            $descricao = isset($body['descricao']) && is_string($body['descricao']) ? trim($body['descricao']) : '';
            if ($descricao === '') {
                return $this->json($response, ['message' => 'descricao é obrigatória'], 400);
            }

            $tipo = isset($body['tipo']) ? (int) $body['tipo'] : 1;
            if ($tipo < 1 || $tipo > 3) {
                $tipo = 1;
            }
            $categoria = isset($body['categoria']) && is_string($body['categoria']) ? trim($body['categoria']) : 'todas';
            if (!in_array($categoria, ['todas', 'benefícios', 'eventos'], true)) {
                $categoria = 'todas';
            }
            $hashtags = isset($body['hashtags']) && (is_string($body['hashtags']) || is_array($body['hashtags']))
                ? (is_array($body['hashtags']) ? implode(',', array_map('trim', $body['hashtags'])) : trim($body['hashtags']))
                : null;
            $titulo = isset($body['titulo']) && is_string($body['titulo']) ? trim($body['titulo']) : null;
            $imagemUrl1 = isset($body['imagem_url_1']) && is_string($body['imagem_url_1']) ? trim($body['imagem_url_1']) : null;
            $imagemUrl2 = isset($body['imagem_url_2']) && is_string($body['imagem_url_2']) ? trim($body['imagem_url_2']) : null;
            $imagemUrl3 = isset($body['imagem_url_3']) && is_string($body['imagem_url_3']) ? trim($body['imagem_url_3']) : null;
            $imagemUrl4 = isset($body['imagem_url_4']) && is_string($body['imagem_url_4']) ? trim($body['imagem_url_4']) : null;
            $imagemUrl5 = isset($body['imagem_url_5']) && is_string($body['imagem_url_5']) ? trim($body['imagem_url_5']) : null;
            $avatarUrl = isset($body['avatar_url']) && is_string($body['avatar_url']) ? trim($body['avatar_url']) : null;
            $promocaoValidade = isset($body['promocao_validade']) && is_string($body['promocao_validade']) ? trim($body['promocao_validade']) : null;
            $promocaoLimite = isset($body['promocao_limite']) && is_string($body['promocao_limite']) ? trim($body['promocao_limite']) : null;
            $promocaoCodigo = isset($body['promocao_codigo']) && is_string($body['promocao_codigo']) ? trim($body['promocao_codigo']) : null;

            $fotoPrincipal = $db->fetchOne(
                'SELECT link FROM fotos_estabelecimento WHERE estabelecimento_id = ? AND tipo_foto = ? LIMIT 1',
                [$id, 'principal'],
                [\PDO::PARAM_INT, \PDO::PARAM_STR]
            );
            $avatarUrl = $avatarUrl ?? ($fotoPrincipal !== null && $fotoPrincipal !== false && (string) $fotoPrincipal !== '' ? trim((string) $fotoPrincipal) : null);

            $data = [
                'estabelecimento_id' => $id,
                'tipo' => $tipo,
                'descricao' => $descricao,
                'titulo' => $titulo,
                'categoria' => $categoria,
                'hashtags' => $hashtags,
                'imagem_url_1' => $imagemUrl1,
                'imagem_url_2' => $imagemUrl2,
                'imagem_url_3' => $imagemUrl3,
                'imagem_url_4' => $imagemUrl4,
                'imagem_url_5' => $imagemUrl5,
                'avatar_url' => $avatarUrl,
                'promocao_validade' => $promocaoValidade,
                'promocao_limite' => $promocaoLimite,
                'promocao_codigo' => $promocaoCodigo,
            ];
            $types = [
                'estabelecimento_id' => \PDO::PARAM_INT,
                'tipo' => \PDO::PARAM_INT,
                'descricao' => \PDO::PARAM_STR,
                'titulo' => \PDO::PARAM_STR,
                'categoria' => \PDO::PARAM_STR,
                'hashtags' => \PDO::PARAM_STR,
                'imagem_url_1' => \PDO::PARAM_STR,
                'imagem_url_2' => \PDO::PARAM_STR,
                'imagem_url_3' => \PDO::PARAM_STR,
                'imagem_url_4' => \PDO::PARAM_STR,
                'imagem_url_5' => \PDO::PARAM_STR,
                'avatar_url' => \PDO::PARAM_STR,
                'promocao_validade' => \PDO::PARAM_STR,
                'promocao_limite' => \PDO::PARAM_STR,
                'promocao_codigo' => \PDO::PARAM_STR,
            ];

            $db->insert('posts_estabelecimento', $data, $types);
            $newId = (int) $db->lastInsertId();

            $post = [
                'id' => 'estab_' . $id . '_post' . $newId,
                'id_estabelecimento' => $id,
                'post_id' => $newId,
                'descricao' => $descricao,
                'titulo' => $titulo !== null ? $titulo : '',
                'tipo' => $tipo,
                'categoria' => $categoria,
            ];
            if ($avatarUrl !== null) {
                $post['post_foto'] = $avatarUrl;
            }
            if ($imagemUrl1 !== null) {
                $post['img'] = $imagemUrl1;
            }

            return $this->json($response, [
                'message' => 'Post criado com sucesso',
                'post' => $post,
            ], 201);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/estabelecimentos/{id}/posts/{postId} - Atualiza um post do estabelecimento (apenas gerente). Requer JWT.
     * Body parcial: descricao, titulo, tipo, categoria, hashtags, imagem_url_*, avatar_url, promocao_*.
     */
    public function atualizarPost(Request $request, Response $response, array $args): Response
    {
        try {
            $id = isset($args['id']) ? (int) $args['id'] : 0;
            $postId = isset($args['postId']) ? (int) $args['postId'] : 0;
            if ($id <= 0 || $postId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento e do post são obrigatórios'], 400);
            }

            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Sem permissão para editar este post'], 403);
            }

            $db = Database::getConnection();
            $row = $db->fetchAssociative(
                'SELECT id, id_usuario FROM estabelecimentos WHERE id = ?',
                [$id],
                [\PDO::PARAM_INT]
            );
            if ($row === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            $idUsuario = $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null;
            if ($idUsuario !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para editar posts deste estabelecimento'], 403);
            }

            $postRow = $db->fetchAssociative(
                'SELECT id FROM posts_estabelecimento WHERE id = ? AND estabelecimento_id = ?',
                [$postId, $id],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if ($postRow === false) {
                return $this->json($response, ['message' => 'Post não encontrado'], 404);
            }

            $body = $request->getParsedBody() ?? [];
            $allowed = [
                'descricao' => \PDO::PARAM_STR,
                'titulo' => \PDO::PARAM_STR,
                'tipo' => \PDO::PARAM_INT,
                'categoria' => \PDO::PARAM_STR,
                'hashtags' => \PDO::PARAM_STR,
                'imagem_url_1' => \PDO::PARAM_STR,
                'imagem_url_2' => \PDO::PARAM_STR,
                'imagem_url_3' => \PDO::PARAM_STR,
                'imagem_url_4' => \PDO::PARAM_STR,
                'imagem_url_5' => \PDO::PARAM_STR,
                'avatar_url' => \PDO::PARAM_STR,
                'promocao_validade' => \PDO::PARAM_STR,
                'promocao_limite' => \PDO::PARAM_STR,
                'promocao_codigo' => \PDO::PARAM_STR,
            ];
            $sets = [];
            $params = [];
            $types = [];
            foreach ($allowed as $key => $paramType) {
                if (!array_key_exists($key, $body)) {
                    continue;
                }
                $val = $body[$key];
                if ($paramType === \PDO::PARAM_INT) {
                    $val = $val === null || $val === '' ? null : (int) $val;
                } else {
                    $val = $val === null ? null : (string) $val;
                }
                if ($paramType === \PDO::PARAM_STR && $key === 'categoria' && $val !== null && !in_array($val, ['todas', 'benefícios', 'eventos'], true)) {
                    continue;
                }
                if ($paramType === \PDO::PARAM_INT && $key === 'tipo' && ($val < 1 || $val > 3)) {
                    continue;
                }
                $sets[] = "`{$key}` = ?";
                $params[] = $val;
                $types[] = $paramType;
            }
            if ($sets === []) {
                return $this->json($response, ['message' => 'Nenhum campo editável enviado', 'updated' => false], 200);
            }
            $params[] = $postId;
            $types[] = \PDO::PARAM_INT;
            $db->executeStatement(
                'UPDATE posts_estabelecimento SET ' . implode(', ', $sets) . ' WHERE id = ?',
                $params,
                $types
            );

            return $this->json($response, ['message' => 'Post atualizado com sucesso', 'updated' => true], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /foto_estabelecimento/{id}/{filename} - Serve ficheiro de foto do estabelecimento.
     */
    public function servirFoto(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $filename = $args['filename'] ?? '';
        if ($id <= 0 || $filename === '' || preg_match('/[^a-zA-Z0-9._-]/', $filename)) {
            return $response->withStatus(404);
        }
        $path = dirname(__DIR__, 2) . '/storage/uploads/foto_estabelecimento/' . $id . '/' . $filename;
        if (!is_file($path)) {
            return $response->withStatus(404);
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $contentType = $mimes[$ext] ?? 'application/octet-stream';
        $body = $response->getBody();
        $body->write(file_get_contents($path));
        return $response->withHeader('Content-Type', $contentType);
    }

    /**
     * GET /foto_post/{id}/{filename} - Serve ficheiro de imagem de post (upload de post).
     */
    public function servirFotoPost(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $filename = $args['filename'] ?? '';
        if ($id <= 0 || $filename === '' || preg_match('/[^a-zA-Z0-9._-]/', $filename)) {
            return $response->withStatus(404);
        }
        $path = dirname(__DIR__, 2) . '/storage/uploads/post_imagem/' . $id . '/' . $filename;
        if (!is_file($path)) {
            return $response->withStatus(404);
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $contentType = $mimes[$ext] ?? 'application/octet-stream';
        $body = $response->getBody();
        $body->write(file_get_contents($path));
        return $response->withHeader('Content-Type', $contentType);
    }

    /**
     * Remove fotos existentes de um tipo (usado na edição: substituir principal, exterior, cardapio, pratos_bebidas).
     * Apaga ficheiros do disco e registos em fotos_estabelecimento.
     */
    private function removerFotosExistentesPorTipo(int $estabelecimentoId, string $tipo, $db): void
    {
        $rows = $db->fetchAllAssociative(
            'SELECT id, link FROM fotos_estabelecimento WHERE estabelecimento_id = ? AND tipo_foto = ?',
            [$estabelecimentoId, $tipo],
            [\PDO::PARAM_INT, \PDO::PARAM_STR]
        );
        $storageBase = dirname(__DIR__, 2) . '/storage/uploads/foto_estabelecimento/' . $estabelecimentoId . '/';
        foreach ($rows as $r) {
            $path = parse_url($r['link'], PHP_URL_PATH);
            $filename = $path !== null ? basename($path) : '';
            if ($filename !== '' && preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
                $filePath = $storageBase . $filename;
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }
            $db->delete('fotos_estabelecimento', ['id' => (int) $r['id']], ['id' => \PDO::PARAM_INT]);
        }
    }

    /**
     * Processa fotos enviadas na edição (POST .../fotos).
     * Aceita foto_principal, foto_interior, foto_exterior, foto_cardapio, foto_pratos_bebidas, foto_clientes (vários por campo).
     * Apenas principal substitui a existente; exterior, interior, cardapio, pratos_bebidas e clientes sempre adicionam.
     *
     * @return int Número de fotos inseridas
     */
    private function processarFotosEdicao(Request $request, int $estabelecimentoId, $db): int
    {
        $tiposFoto = ['principal', 'interior', 'exterior', 'cardapio', 'pratos_bebidas', 'clientes'];
        $mapCampoParaTipo = [
            'foto_principal' => 'principal',
            'foto_interior' => 'interior',
            'foto_exterior' => 'exterior',
            'foto_cardapio' => 'cardapio',
            'foto_pratos_bebidas' => 'pratos_bebidas',
            'foto_clientes' => 'clientes',
        ];
        $tiposSubstituir = ['principal'];
        $extPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $maxBytes = 5 * 1024 * 1024;

        $config = \PpaCarris\Api\Config\App::getConfig();
        $baseUrl = rtrim($config['app']['url'] ?? '', '/');
        $basePath = trim((string) \PpaCarris\Api\Config\App::env('APP_BASE_PATH', ''), '/');
        $pathPrefix = $basePath !== '' ? $basePath . '/' : '';
        $storageDir = dirname(__DIR__, 2) . '/storage/uploads/foto_estabelecimento/' . $estabelecimentoId;
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0755, true);
        }

        $uploadedFiles = $request->getUploadedFiles();
        $arquivos = [];
        foreach ($uploadedFiles as $campo => $valor) {
            if ($valor instanceof \Psr\Http\Message\UploadedFileInterface) {
                $tipo = $mapCampoParaTipo[$campo] ?? null;
                if ($tipo !== null && $valor->getError() === UPLOAD_ERR_OK) {
                    $arquivos[] = ['tipo' => $tipo, 'file' => $valor];
                }
            } elseif (is_array($valor)) {
                foreach ($valor as $subTipo => $fileOuLista) {
                    $tipo = is_string($subTipo) && in_array($subTipo, $tiposFoto, true) ? $subTipo : null;
                    $lista = is_array($fileOuLista) ? $fileOuLista : [$fileOuLista];
                    foreach ($lista as $f) {
                        if ($f instanceof \Psr\Http\Message\UploadedFileInterface && $f->getError() === UPLOAD_ERR_OK) {
                            $t = $tipo ?? $mapCampoParaTipo[$campo] ?? 'principal';
                            $arquivos[] = ['tipo' => $t, 'file' => $f];
                        }
                    }
                }
            }
        }

        $inseridas = 0;
        foreach ($arquivos as $item) {
            $file = $item['file'];
            $tipo = $item['tipo'];
            if (!($file instanceof \Psr\Http\Message\UploadedFileInterface) || $file->getError() !== UPLOAD_ERR_OK) {
                continue;
            }
            if (!in_array($tipo, $tiposFoto, true)) {
                continue;
            }
            $clientName = $file->getClientFilename() ?? 'image';
            $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION)) ?: 'jpg';
            if (!in_array($ext, $extPermitidas, true)) {
                continue;
            }
            $stream = $file->getStream();
            $size = $stream->getSize();
            if ($size !== null && $size > $maxBytes) {
                continue;
            }
            if (in_array($tipo, $tiposSubstituir, true)) {
                $this->removerFotosExistentesPorTipo($estabelecimentoId, $tipo, $db);
            }
            $hash = bin2hex(random_bytes(8));
            $filename = $hash . '.' . $ext;
            $path = $storageDir . '/' . $filename;
            try {
                $file->moveTo($path);
            } catch (\Throwable $e) {
                continue;
            }
            $link = $baseUrl . '/' . $pathPrefix . 'foto_estabelecimento/' . $estabelecimentoId . '/' . $filename;
            $db->insert('fotos_estabelecimento', [
                'estabelecimento_id' => $estabelecimentoId,
                'tipo_foto' => $tipo,
                'link' => $link,
            ], [
                'estabelecimento_id' => \PDO::PARAM_INT,
                'tipo_foto' => \PDO::PARAM_STR,
                'link' => \PDO::PARAM_STR,
            ]);
            ++$inseridas;
        }

        return $inseridas;
    }

    /**
     * Processa fotos enviadas no criar-completo (multipart).
     * Campos: foto_principal, foto_interior, foto_exterior, foto_cardapio, foto_pratos_bebidas, foto_clientes.
     * Também aceita fotos[principal], fotos[interior], etc. (array).
     */
    private function processarFotosCriarCompleto(Request $request, int $estabelecimentoId, $db): array
    {
        $uploadedFiles = $request->getUploadedFiles();
        if (empty($uploadedFiles)) {
            return [];
        }

        $tiposFoto = ['principal', 'interior', 'exterior', 'cardapio', 'pratos_bebidas', 'clientes'];
        $mapCampoParaTipo = [
            'foto_principal' => 'principal',
            'foto_interior' => 'interior',
            'foto_exterior' => 'exterior',
            'foto_cardapio' => 'cardapio',
            'foto_pratos_bebidas' => 'pratos_bebidas',
            'foto_clientes' => 'clientes',
        ];
        $mimesPermitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $extPermitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $maxBytes = 5 * 1024 * 1024;

        $config = \PpaCarris\Api\Config\App::getConfig();
        $baseUrl = rtrim($config['app']['url'] ?? '', '/');
        $basePath = trim((string) \PpaCarris\Api\Config\App::env('APP_BASE_PATH', ''), '/');
        $pathPrefix = $basePath !== '' ? $basePath . '/' : '';
        $storageDir = dirname(__DIR__, 2) . '/storage/uploads/foto_estabelecimento/' . $estabelecimentoId;
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0755, true);
        }

        $arquivos = [];
        foreach ($uploadedFiles as $campo => $valor) {
            if ($valor instanceof \Psr\Http\Message\UploadedFileInterface) {
                $tipo = $mapCampoParaTipo[$campo] ?? null;
                if ($tipo !== null && $valor->getError() === UPLOAD_ERR_OK) {
                    $arquivos[] = ['tipo' => $tipo, 'file' => $valor];
                }
            } elseif (is_array($valor)) {
                foreach ($valor as $subTipo => $fileOuLista) {
                    $tipo = is_string($subTipo) && in_array($subTipo, $tiposFoto, true) ? $subTipo : null;
                    $lista = is_array($fileOuLista) ? $fileOuLista : [$fileOuLista];
                    foreach ($lista as $f) {
                        if ($f instanceof \Psr\Http\Message\UploadedFileInterface && $f->getError() === UPLOAD_ERR_OK) {
                            $t = $tipo ?? $mapCampoParaTipo[$campo] ?? 'principal';
                            $arquivos[] = ['tipo' => $t, 'file' => $f];
                        }
                    }
                }
            }
        }

        $inseridas = [];
        foreach ($arquivos as $item) {
            $file = $item['file'];
            $tipo = $item['tipo'];
            if (!($file instanceof \Psr\Http\Message\UploadedFileInterface) || $file->getError() !== UPLOAD_ERR_OK) {
                continue;
            }
            if (!in_array($tipo, $tiposFoto, true)) {
                continue;
            }
            $clientName = $file->getClientFilename() ?? 'image';
            $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION)) ?: 'jpg';
            if (!in_array($ext, $extPermitidas, true)) {
                continue;
            }
            $stream = $file->getStream();
            $size = $stream->getSize();
            if ($size !== null && $size > $maxBytes) {
                continue;
            }
            $hash = bin2hex(random_bytes(8));
            $filename = $hash . '.' . $ext;
            $path = $storageDir . '/' . $filename;
            try {
                $file->moveTo($path);
            } catch (\Throwable $e) {
                continue;
            }
            $link = $baseUrl . '/' . $pathPrefix . 'foto_estabelecimento/' . $estabelecimentoId . '/' . $filename;
            $db->insert('fotos_estabelecimento', [
                'estabelecimento_id' => $estabelecimentoId,
                'tipo_foto' => $tipo,
                'link' => $link,
            ], [
                'estabelecimento_id' => \PDO::PARAM_INT,
                'tipo_foto' => \PDO::PARAM_STR,
                'link' => \PDO::PARAM_STR,
            ]);
            $inseridas[] = [
                'id' => (int) $db->lastInsertId(),
                'tipo_foto' => $tipo,
                'link' => $link,
            ];
        }

        return $inseridas;
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
