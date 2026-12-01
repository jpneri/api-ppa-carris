<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\Database;

class BeneficiosController
{
    /**
     * GET /api/v1/estabelecimentos/{id}/beneficios - Lista os benefícios do estabelecimento.
     * Apenas o utilizador associado (id_usuario) do estabelecimento pode listar. Requer JWT.
     * Usa estabelecimento_id (FK) para filtrar.
     */
    public function listarPorEstabelecimento(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $estabelecimentoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $podeGerir = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ? AND id_usuario = ?',
                [$estabelecimentoId, $userId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if (!$podeGerir) {
                return $this->json($response, ['message' => 'Sem permissão para listar benefícios deste estabelecimento'], 403);
            }

            $rows = $db->fetchAllAssociative(
                'SELECT id, estabelecimento, estabelecimento_id, nivel_utilizador, titulo_utilizador, relacionamento,
                        necessita_reserva, descricao_criterios, tipo_beneficio, porcentagem_desconto,
                        valor_desconto_fixo, valor_minimo, hashtag_sistema, cartao_fidelidade_detalhes,
                        quantidade_fidelidade, item_oferta, data_inicio, data_fim, foto_url
                 FROM beneficios
                 WHERE estabelecimento_id = ?
                 ORDER BY id ASC',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );

            $beneficios = [];
            foreach ($rows as $row) {
                $beneficios[] = $this->rowToBeneficioResponse($row);
            }

            return $this->json($response, ['beneficios' => $beneficios], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/{id}/beneficios - Cria um benefício para o estabelecimento.
     * Apenas o utilizador associado (id_usuario) do estabelecimento pode criar. Requer JWT.
     * Body: nivel_utilizador, titulo_utilizador, relacionamento, necessita_reserva, tipo_beneficio,
     * porcentagem_desconto, valor_desconto_fixo, valor_minimo, descricao_criterios, hashtag_sistema,
     * cartao_fidelidade_detalhes, quantidade_fidelidade, item_oferta, data_inicio, data_fim, foto_url,
     * texto_post (opcional; texto já formatado para o post; usado como descricao do post no feed).
     */
    public function criar(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $estabelecimentoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $estab = $db->fetchAssociative(
                'SELECT id, nome, id_usuario FROM estabelecimentos WHERE id = ?',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );
            if ($estab === false) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }
            if ((int) ($estab['id_usuario'] ?? 0) !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para criar benefícios neste estabelecimento'], 403);
            }

            $body = $request->getParsedBody() ?? [];
            $allowed = [
                'nivel_utilizador' => \PDO::PARAM_STR,
                'titulo_utilizador' => \PDO::PARAM_STR,
                'relacionamento' => \PDO::PARAM_STR,
                'necessita_reserva' => \PDO::PARAM_STR,
                'tipo_beneficio' => \PDO::PARAM_STR,
                'porcentagem_desconto' => \PDO::PARAM_STR,
                'valor_desconto_fixo' => \PDO::PARAM_STR,
                'valor_minimo' => \PDO::PARAM_STR,
                'descricao_criterios' => \PDO::PARAM_STR,
                'hashtag_sistema' => \PDO::PARAM_STR,
                'cartao_fidelidade_detalhes' => \PDO::PARAM_STR,
                'quantidade_fidelidade' => \PDO::PARAM_INT,
                'item_oferta' => \PDO::PARAM_STR,
                'data_inicio' => \PDO::PARAM_STR,
                'data_fim' => \PDO::PARAM_STR,
                'foto_url' => \PDO::PARAM_STR,
            ];

            $cols = ['estabelecimento_id', 'estabelecimento'];
            $params = [$estabelecimentoId, (string) ($estab['nome'] ?? '')];
            $types = [\PDO::PARAM_INT, \PDO::PARAM_STR];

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
                $cols[] = "`{$key}`";
                $params[] = $val;
                $types[] = $paramType;
            }

            $placeholders = array_fill(0, count($params), '?');
            $sql = 'INSERT INTO beneficios (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
            $db->executeStatement($sql, $params, $types);

            $newId = (int) $db->lastInsertId();
            $row = $db->fetchAssociative(
                'SELECT id, estabelecimento, estabelecimento_id, nivel_utilizador, titulo_utilizador, relacionamento,
                        necessita_reserva, descricao_criterios, tipo_beneficio, porcentagem_desconto,
                        valor_desconto_fixo, valor_minimo, hashtag_sistema, cartao_fidelidade_detalhes,
                        quantidade_fidelidade, item_oferta, data_inicio, data_fim, foto_url
                 FROM beneficios WHERE id = ?',
                [$newId],
                [\PDO::PARAM_INT]
            );

            $beneficioRow = $row !== false ? $row : [];
            $postId = null;

            // Texto do post: usar texto_post do body (igual à preview do app) ou fallback
            $textoPostBody = isset($body['texto_post']) && is_string($body['texto_post']) ? trim($body['texto_post']) : '';
            if ($textoPostBody !== '') {
                $descricaoPost = $textoPostBody;
            } else {
                $descricaoPost = $this->buildDescricaoPostFromBeneficio($beneficioRow);
                $descricaoPost = trim($descricaoPost) !== '' ? trim($descricaoPost) : 'Benefício do estabelecimento';
            }

            $promocaoValidade = null;
            if (!empty($beneficioRow['data_inicio']) && !empty($beneficioRow['data_fim'])) {
                $promocaoValidade = 'Válido de ' . (string) $beneficioRow['data_inicio'] . ' a ' . (string) $beneficioRow['data_fim'];
            } elseif (!empty($beneficioRow['data_inicio'])) {
                $promocaoValidade = 'A partir de ' . (string) $beneficioRow['data_inicio'];
            } elseif (!empty($beneficioRow['data_fim'])) {
                $promocaoValidade = 'Até ' . (string) $beneficioRow['data_fim'];
            }
            $criteriosStr = isset($beneficioRow['descricao_criterios']) && $beneficioRow['descricao_criterios'] !== '' ? (string) $beneficioRow['descricao_criterios'] : '';
            $extracted = $this->extractPromocaoFromCriterios($criteriosStr);

            $fotoPrincipalEstab = $db->fetchOne(
                'SELECT link FROM fotos_estabelecimento WHERE estabelecimento_id = ? AND tipo_foto = ? LIMIT 1',
                [$estabelecimentoId, 'principal'],
                [\PDO::PARAM_INT, \PDO::PARAM_STR]
            );
            $avatarUrl = ($fotoPrincipalEstab !== null && $fotoPrincipalEstab !== false && (string) $fotoPrincipalEstab !== '') ? trim((string) $fotoPrincipalEstab) : null;

            $postData = [
                'estabelecimento_id' => $estabelecimentoId,
                'tipo' => 2,
                'descricao' => $descricaoPost,
                'categoria' => 'benefícios',
                'hashtags' => isset($beneficioRow['hashtag_sistema']) && $beneficioRow['hashtag_sistema'] !== '' ? (string) $beneficioRow['hashtag_sistema'] : null,
                'imagem_url_1' => isset($beneficioRow['foto_url']) && $beneficioRow['foto_url'] !== '' ? (string) $beneficioRow['foto_url'] : null,
                'avatar_url' => $avatarUrl,
                'promocao_validade' => $promocaoValidade,
                'promocao_limite' => $extracted['limite'],
                'promocao_codigo' => $extracted['codigo'] ?? 'PASSAPORAQUI',
                'beneficio_id' => $newId,
            ];
            $postTypes = [
                'estabelecimento_id' => \PDO::PARAM_INT,
                'tipo' => \PDO::PARAM_INT,
                'descricao' => \PDO::PARAM_STR,
                'categoria' => \PDO::PARAM_STR,
                'hashtags' => \PDO::PARAM_STR,
                'imagem_url_1' => \PDO::PARAM_STR,
                'avatar_url' => \PDO::PARAM_STR,
                'promocao_validade' => \PDO::PARAM_STR,
                'promocao_limite' => \PDO::PARAM_STR,
                'promocao_codigo' => \PDO::PARAM_STR,
                'beneficio_id' => \PDO::PARAM_INT,
            ];
            $postNaoCriado = false;
            try {
                $db->insert('posts_estabelecimento', $postData, $postTypes);
                $postId = (int) $db->lastInsertId();
            } catch (\Throwable $e) {
                $postNaoCriado = true;
                error_log('[BeneficiosController] Post estabelecimento não criado ao criar benefício ' . $newId . ': ' . $e->getMessage());
            }

            $responseData = [
                'message' => 'Benefício criado com sucesso',
                'beneficio' => $this->rowToBeneficioResponse(array_merge(['id' => $newId, 'estabelecimento_id' => $estabelecimentoId, 'estabelecimento' => $estab['nome'] ?? ''], $beneficioRow)),
            ];
            if ($postId !== null) {
                $responseData['post_id'] = $postId;
            }
            if ($postNaoCriado) {
                $responseData['post_estabelecimento_nao_criado'] = true;
            }

            return $this->json($response, $responseData, 201);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/beneficios/{id} - Atualização parcial de um benefício.
     * Apenas o utilizador associado (id_usuario) do estabelecimento ao qual o benefício pertence pode atualizar. Requer JWT.
     * Permissão via estabelecimento_id (FK).
     */
    public function atualizar(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $beneficioId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($beneficioId <= 0) {
                return $this->json($response, ['message' => 'ID do benefício é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $beneficio = $db->fetchAssociative(
                'SELECT id, estabelecimento, estabelecimento_id, nivel_utilizador, titulo_utilizador, relacionamento,
                        necessita_reserva, descricao_criterios, tipo_beneficio, porcentagem_desconto,
                        valor_desconto_fixo, valor_minimo, hashtag_sistema, cartao_fidelidade_detalhes,
                        quantidade_fidelidade, item_oferta, data_inicio, data_fim, foto_url
                 FROM beneficios WHERE id = ?',
                [$beneficioId],
                [\PDO::PARAM_INT]
            );
            if ($beneficio === false) {
                return $this->json($response, ['message' => 'Benefício não encontrado'], 404);
            }

            $estabelecimentoId = isset($beneficio['estabelecimento_id']) && $beneficio['estabelecimento_id'] !== null
                ? (int) $beneficio['estabelecimento_id'] : null;
            if ($estabelecimentoId === null) {
                return $this->json($response, ['message' => 'Benefício sem estabelecimento associado (estabelecimento_id); migre os dados'], 403);
            }

            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );
            if ($idUsuarioEstab === false || $idUsuarioEstab === null || (int) $idUsuarioEstab !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para editar este benefício'], 403);
            }

            $body = $request->getParsedBody() ?? [];
            $allowed = [
                'tipo_beneficio' => \PDO::PARAM_STR,
                'porcentagem_desconto' => \PDO::PARAM_STR,
                'valor_desconto_fixo' => \PDO::PARAM_STR,
                'valor_minimo' => \PDO::PARAM_STR,
                'necessita_reserva' => \PDO::PARAM_STR,
                'item_oferta' => \PDO::PARAM_STR,
                'cartao_fidelidade_detalhes' => \PDO::PARAM_STR,
                'quantidade_fidelidade' => \PDO::PARAM_INT,
                'descricao_criterios' => \PDO::PARAM_STR,
                'nivel_utilizador' => \PDO::PARAM_STR,
                'titulo_utilizador' => \PDO::PARAM_STR,
                'relacionamento' => \PDO::PARAM_STR,
                'hashtag_sistema' => \PDO::PARAM_STR,
                'data_inicio' => \PDO::PARAM_STR,
                'data_fim' => \PDO::PARAM_STR,
                'foto_url' => \PDO::PARAM_STR,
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

            $params[] = $beneficioId;
            $types[] = \PDO::PARAM_INT;
            $sql = 'UPDATE beneficios SET ' . implode(', ', $sets) . ' WHERE id = ?';
            $db->executeStatement($sql, $params, $types);

            $atual = $db->fetchAssociative(
                'SELECT id, estabelecimento, estabelecimento_id, nivel_utilizador, titulo_utilizador, relacionamento,
                        necessita_reserva, descricao_criterios, tipo_beneficio, porcentagem_desconto,
                        valor_desconto_fixo, valor_minimo, hashtag_sistema, cartao_fidelidade_detalhes,
                        quantidade_fidelidade, item_oferta, data_inicio, data_fim, foto_url
                 FROM beneficios WHERE id = ?',
                [$beneficioId],
                [\PDO::PARAM_INT]
            );

            return $this->json($response, [
                'message' => 'Benefício atualizado com sucesso',
                'beneficio' => $this->rowToBeneficioResponse($atual !== false ? $atual : $beneficio),
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * DELETE /api/v1/beneficios/{id} - Elimina um benefício.
     * Apenas o utilizador associado (id_usuario) do estabelecimento ao qual o benefício pertence pode eliminar. Requer JWT.
     */
    public function eliminar(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $beneficioId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($beneficioId <= 0) {
                return $this->json($response, ['message' => 'ID do benefício é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $beneficio = $db->fetchAssociative(
                'SELECT id, estabelecimento_id FROM beneficios WHERE id = ?',
                [$beneficioId],
                [\PDO::PARAM_INT]
            );
            if ($beneficio === false) {
                return $this->json($response, ['message' => 'Benefício não encontrado'], 404);
            }

            $estabelecimentoId = isset($beneficio['estabelecimento_id']) && $beneficio['estabelecimento_id'] !== null
                ? (int) $beneficio['estabelecimento_id'] : null;
            if ($estabelecimentoId === null) {
                return $this->json($response, ['message' => 'Benefício sem estabelecimento associado'], 403);
            }

            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );
            if ($idUsuarioEstab === false || $idUsuarioEstab === null || (int) $idUsuarioEstab !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para eliminar este benefício'], 403);
            }

            $db->executeStatement('DELETE FROM beneficios WHERE id = ?', [$beneficioId], [\PDO::PARAM_INT]);

            return $this->json($response, ['message' => 'Benefício eliminado com sucesso'], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * Constrói o texto completo da oferta (título + condições) para o post a partir dos campos do benefício.
     *
     * @param array<string, mixed> $beneficioRow
     */
    private function buildDescricaoPostFromBeneficio(array $beneficioRow): string
    {
        $tipo = isset($beneficioRow['tipo_beneficio']) ? trim((string) $beneficioRow['tipo_beneficio']) : '';
        $tipoLower = strtolower($tipo);

        $titulo = '';
        $pct = isset($beneficioRow['porcentagem_desconto']) && $beneficioRow['porcentagem_desconto'] !== null && $beneficioRow['porcentagem_desconto'] !== ''
            ? (float) $beneficioRow['porcentagem_desconto'] : null;
        $fixo = isset($beneficioRow['valor_desconto_fixo']) && $beneficioRow['valor_desconto_fixo'] !== null && $beneficioRow['valor_desconto_fixo'] !== ''
            ? (float) $beneficioRow['valor_desconto_fixo'] : null;
        $min = isset($beneficioRow['valor_minimo']) && $beneficioRow['valor_minimo'] !== null && $beneficioRow['valor_minimo'] !== ''
            ? (float) $beneficioRow['valor_minimo'] : null;

        if (str_contains($tipoLower, 'percentagem') || str_contains($tipoLower, 'porcentagem') || ($tipoLower !== '' && str_contains($tipoLower, 'desconto') && !str_contains($tipoLower, 'valor')) || ($tipo === '' && $pct !== null)) {
            if ($pct !== null) {
                $titulo = (string) $pct . '% de desconto';
                if ($min !== null) {
                    $titulo .= ' em pedidos acima de ' . (string) (int) $min . '€';
                }
            }
        } elseif (str_contains($tipoLower, 'valor') || $fixo !== null) {
            if ($fixo !== null) {
                $titulo = (string) (int) $fixo . '€ de desconto';
                if ($min !== null) {
                    $titulo .= ' em pedidos acima de ' . (int) $min . '€';
                }
            }
        } elseif (str_contains($tipoLower, 'pague') || str_contains($tipoLower, 'leve')) {
            $item = isset($beneficioRow['item_oferta']) && $beneficioRow['item_oferta'] !== '' ? trim((string) $beneficioRow['item_oferta']) : null;
            $titulo = 'Pague 1, leve 2';
            if ($item !== null) {
                $titulo .= ' – ' . $item;
            }
        } elseif (str_contains($tipoLower, 'fidelidade') || str_contains($tipoLower, 'cartao')) {
            $detalhes = isset($beneficioRow['cartao_fidelidade_detalhes']) && $beneficioRow['cartao_fidelidade_detalhes'] !== ''
                ? trim((string) $beneficioRow['cartao_fidelidade_detalhes']) : null;
            $qtd = isset($beneficioRow['quantidade_fidelidade']) && $beneficioRow['quantidade_fidelidade'] !== null && $beneficioRow['quantidade_fidelidade'] !== ''
                ? (int) $beneficioRow['quantidade_fidelidade'] : null;
            if ($detalhes !== null) {
                $titulo = $detalhes;
                if ($qtd !== null) {
                    $titulo .= ' (' . $qtd . ' utilizações)';
                }
            } elseif ($qtd !== null) {
                $titulo = 'Cartão fidelidade – ' . $qtd . ' utilizações';
            }
        }
        if ($titulo === '' && $tipo !== '') {
            $titulo = $tipo;
        }
        if ($titulo === '') {
            $titulo = 'Oferta especial';
        }

        $criterios = isset($beneficioRow['descricao_criterios']) && $beneficioRow['descricao_criterios'] !== null && $beneficioRow['descricao_criterios'] !== ''
            ? trim((string) $beneficioRow['descricao_criterios']) : '';
        if ($criterios !== '') {
            $descricao = $titulo . '. ' . $criterios;
        } else {
            $descricao = $titulo;
        }

        return $descricao;
    }

    /**
     * Extrai promocao_limite e promocao_codigo de descricao_criterios (ex.: "Limitado a X utilizações", "código X").
     *
     * @return array{limite: ?string, codigo: ?string}
     */
    private function extractPromocaoFromCriterios(string $descricaoCriterios): array
    {
        $limite = null;
        $codigo = null;
        $texto = trim($descricaoCriterios);
        if ($texto === '') {
            return ['limite' => null, 'codigo' => null];
        }
        if (preg_match('/Limitado a (\d+)\s*utiliza[çc](?:ões|oes)(?:\s+por cliente)?/ui', $texto, $m)) {
            $limite = 'Limitado a ' . $m[1] . ' utilizações';
            if (preg_match('/utiliza[çc](?:ões|oes)\s+por cliente/ui', $texto)) {
                $limite .= ' por cliente';
            }
        }
        if (preg_match('/c[óo]digo\s+([A-Za-z0-9]+)/ui', $texto, $m)) {
            $codigo = trim($m[1]);
        }
        return ['limite' => $limite, 'codigo' => $codigo];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function rowToBeneficioResponse(array $row): array
    {
        $estabId = isset($row['estabelecimento_id']) && $row['estabelecimento_id'] !== null && $row['estabelecimento_id'] !== ''
            ? (int) $row['estabelecimento_id'] : null;
        return [
            'id' => (int) ($row['id'] ?? 0),
            'estabelecimento' => (string) ($row['estabelecimento'] ?? ''),
            'estabelecimento_id' => $estabId,
            'nivel_utilizador' => $row['nivel_utilizador'] ?? null,
            'titulo_utilizador' => $row['titulo_utilizador'] ?? null,
            'relacionamento' => $row['relacionamento'] ?? null,
            'necessita_reserva' => $row['necessita_reserva'] ?? null,
            'descricao_criterios' => $row['descricao_criterios'] ?? null,
            'tipo_beneficio' => $row['tipo_beneficio'] ?? null,
            'porcentagem_desconto' => isset($row['porcentagem_desconto']) && $row['porcentagem_desconto'] !== null && $row['porcentagem_desconto'] !== '' ? (float) $row['porcentagem_desconto'] : null,
            'valor_desconto_fixo' => isset($row['valor_desconto_fixo']) && $row['valor_desconto_fixo'] !== null && $row['valor_desconto_fixo'] !== '' ? (float) $row['valor_desconto_fixo'] : null,
            'valor_minimo' => isset($row['valor_minimo']) && $row['valor_minimo'] !== null && $row['valor_minimo'] !== '' ? (float) $row['valor_minimo'] : null,
            'hashtag_sistema' => $row['hashtag_sistema'] ?? null,
            'cartao_fidelidade_detalhes' => $row['cartao_fidelidade_detalhes'] ?? null,
            'quantidade_fidelidade' => isset($row['quantidade_fidelidade']) && $row['quantidade_fidelidade'] !== null && $row['quantidade_fidelidade'] !== '' ? (int) $row['quantidade_fidelidade'] : null,
            'item_oferta' => $row['item_oferta'] ?? null,
            'data_inicio' => isset($row['data_inicio']) && $row['data_inicio'] !== null && $row['data_inicio'] !== '' ? (string) $row['data_inicio'] : null,
            'data_fim' => isset($row['data_fim']) && $row['data_fim'] !== null && $row['data_fim'] !== '' ? (string) $row['data_fim'] : null,
            'foto_url' => isset($row['foto_url']) && $row['foto_url'] !== null && $row['foto_url'] !== '' ? (string) $row['foto_url'] : null,
        ];
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
