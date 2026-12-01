<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\Database;

class CartoesFidelidadeController
{
    private const STATUS_VALIDOS = ['aberto', 'concluido', 'expirado'];

    /**
     * GET /api/v1/estabelecimentos/{id}/cartoes-fidelidade
     * Lista os cartões de fidelidade em uso do estabelecimento.
     * Apenas o utilizador associado (id_usuario) pode listar. Query: ?status=aberto|concluido|expirado (opcional).
     */
    public function listarPorEstabelecimento(Request $request, Response $response, array $args): Response
    {
        try {
            $userId = $this->getUserId($request);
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
                return $this->json($response, ['message' => 'Sem permissão para listar cartões deste estabelecimento'], 403);
            }

            $queryParams = $request->getQueryParams();
            $statusFilter = isset($queryParams['status']) && \in_array($queryParams['status'], self::STATUS_VALIDOS, true)
                ? trim((string) $queryParams['status'])
                : null;

            $sql = 'SELECT
                cf.id,
                cf.beneficio_id,
                cf.usuario_id,
                cf.estabelecimento_id,
                cf.progresso_atual,
                cf.status,
                cf.data_inicio,
                cf.data_expiracao,
                cf.data_conclusao,
                cf.created_at,
                cf.updated_at,
                b.quantidade_fidelidade AS quantidade_total,
                b.cartao_fidelidade_detalhes,
                b.item_oferta,
                b.data_fim AS beneficio_data_fim,
                u.nome AS nome_cliente,
                u.email AS email_cliente,
                u.titulo AS titulo_cliente,
                e.nome AS nome_estabelecimento
            FROM cartoes_fidelidade_utilizador cf
            INNER JOIN beneficios b ON b.id = cf.beneficio_id
            INNER JOIN usuarios u ON u.id = cf.usuario_id
            INNER JOIN estabelecimentos e ON e.id = cf.estabelecimento_id
            WHERE cf.estabelecimento_id = ?';
            $params = [$estabelecimentoId];
            $types = [\PDO::PARAM_INT];

            if ($statusFilter !== null) {
                $sql .= " AND (CASE WHEN cf.data_expiracao IS NOT NULL AND cf.data_expiracao < CURDATE() THEN 'expirado' ELSE cf.status END) = ?";
                $params[] = $statusFilter;
                $types[] = \PDO::PARAM_STR;
            }

            $sql .= ' ORDER BY cf.data_inicio DESC';

            $rows = $db->fetchAllAssociative($sql, $params, $types);
            $cartoes = [];
            foreach ($rows as $row) {
                $cartoes[] = $this->rowToCartaoResponse($row);
            }

            return $this->json($response, ['cartoes' => $cartoes], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/estabelecimentos/{id}/cartoes-fidelidade
     * Cria/ativa um cartão de fidelidade para um cliente (beneficio_id + usuario_id).
     * Body: beneficio_id (int), usuario_id (int), progresso_inicial (int, opcional, default 0).
     */
    public function criar(Request $request, Response $response, array $args): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $estabelecimentoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $body = $request->getParsedBody() ?? [];
            $beneficioId = isset($body['beneficio_id']) ? (int) $body['beneficio_id'] : 0;
            $usuarioId = isset($body['usuario_id']) ? (int) $body['usuario_id'] : 0;
            $progressoInicial = isset($body['progresso_inicial']) ? (int) $body['progresso_inicial'] : 0;
            if ($progressoInicial < 0) {
                $progressoInicial = 0;
            }

            if ($beneficioId <= 0 || $usuarioId <= 0) {
                return $this->json($response, ['message' => 'beneficio_id e usuario_id são obrigatórios e devem ser positivos'], 400);
            }

            $db = Database::getConnection();
            $podeGerir = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ? AND id_usuario = ?',
                [$estabelecimentoId, $userId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if (!$podeGerir) {
                return $this->json($response, ['message' => 'Sem permissão para criar cartões neste estabelecimento'], 403);
            }

            $beneficio = $db->fetchAssociative(
                'SELECT id, estabelecimento_id, quantidade_fidelidade, data_fim FROM beneficios WHERE id = ? AND estabelecimento_id = ?',
                [$beneficioId, $estabelecimentoId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if ($beneficio === false) {
                return $this->json($response, ['message' => 'Benefício não encontrado ou não pertence a este estabelecimento'], 404);
            }

            $estab = $db->fetchAssociative('SELECT nome FROM estabelecimentos WHERE id = ?', [$estabelecimentoId], [\PDO::PARAM_INT]);
            $nomeEstab = $estab !== false && isset($estab['nome']) ? (string) $estab['nome'] : '';

            $existe = $db->fetchOne(
                'SELECT id FROM cartoes_fidelidade_utilizador WHERE beneficio_id = ? AND usuario_id = ?',
                [$beneficioId, $usuarioId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if ($existe !== false && $existe !== null) {
                return $this->json($response, ['message' => 'Já existe um cartão para este benefício e utilizador', 'cartao_id' => (int) $existe], 409);
            }

            $dataExpiracao = null;
            if (!empty($beneficio['data_fim'])) {
                $dataExpiracao = (string) $beneficio['data_fim'];
            }
            $quantidadeTotal = isset($beneficio['quantidade_fidelidade']) && $beneficio['quantidade_fidelidade'] !== null && $beneficio['quantidade_fidelidade'] !== ''
                ? (int) $beneficio['quantidade_fidelidade'] : 1;
            $atingiuTotal = $progressoInicial >= $quantidadeTotal;
            $status = $atingiuTotal ? 'concluido' : 'aberto';
            $dataConclusao = $atingiuTotal ? date('Y-m-d H:i:s') : null;

            $db->insert('cartoes_fidelidade_utilizador', [
                'beneficio_id' => $beneficioId,
                'usuario_id' => $usuarioId,
                'estabelecimento_id' => $estabelecimentoId,
                'progresso_atual' => $progressoInicial,
                'status' => $status,
                'data_inicio' => date('Y-m-d H:i:s'),
                'data_expiracao' => $dataExpiracao,
                'data_conclusao' => $dataConclusao,
            ], [
                'beneficio_id' => \PDO::PARAM_INT,
                'usuario_id' => \PDO::PARAM_INT,
                'estabelecimento_id' => \PDO::PARAM_INT,
                'progresso_atual' => \PDO::PARAM_INT,
                'status' => \PDO::PARAM_STR,
                'data_inicio' => \PDO::PARAM_STR,
                'data_expiracao' => \PDO::PARAM_STR,
                'data_conclusao' => \PDO::PARAM_STR,
            ]);

            $newId = (int) $db->lastInsertId();
            $row = $this->fetchCartaoCompleto($db, $newId);
            $cartao = $row !== null ? $this->rowToCartaoResponse($row) : [
                'id' => $newId,
                'beneficio_id' => $beneficioId,
                'usuario_id' => $usuarioId,
                'estabelecimento_id' => $estabelecimentoId,
                'progresso_atual' => $progressoInicial,
                'quantidade_total' => $quantidadeTotal,
                'status' => $status,
                'data_inicio' => date('Y-m-d H:i:s'),
                'data_expiracao' => $dataExpiracao,
                'data_conclusao' => $dataConclusao,
                'nome_estabelecimento' => $nomeEstab,
            ];

            return $this->json($response, [
                'message' => 'Cartão criado com sucesso',
                'cartao' => $cartao,
            ], 201);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/cartoes-fidelidade/{id}/incrementar
     * +1 carimbo. Só se status = aberto. Se progresso_atual >= quantidade_fidelidade, marca concluido e data_conclusao.
     */
    public function incrementar(Request $request, Response $response, array $args): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $cartaoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($cartaoId <= 0) {
                return $this->json($response, ['message' => 'ID do cartão é obrigatório'], 400);
            }

            $db = Database::getConnection();
            $cartao = $db->fetchAssociative(
                'SELECT cf.id, cf.beneficio_id, cf.usuario_id, cf.estabelecimento_id, cf.progresso_atual, cf.status, cf.data_expiracao,
                        b.quantidade_fidelidade AS quantidade_total
                FROM cartoes_fidelidade_utilizador cf
                INNER JOIN beneficios b ON b.id = cf.beneficio_id
                WHERE cf.id = ?',
                [$cartaoId],
                [\PDO::PARAM_INT]
            );
            if ($cartao === false) {
                return $this->json($response, ['message' => 'Cartão não encontrado'], 404);
            }

            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [(int) $cartao['estabelecimento_id']],
                [\PDO::PARAM_INT]
            );
            if ($idUsuarioEstab === false || $idUsuarioEstab === null || (int) $idUsuarioEstab !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para incrementar este cartão'], 403);
            }

            $statusEfetivo = $cartao['status'];
            if (!empty($cartao['data_expiracao']) && $cartao['data_expiracao'] < date('Y-m-d')) {
                $statusEfetivo = 'expirado';
            }
            if ($statusEfetivo !== 'aberto') {
                return $this->json($response, ['message' => 'Só pode incrementar um cartão em estado aberto'], 400);
            }

            $quantidadeTotal = (int) ($cartao['quantidade_total'] ?? 1);
            if ($quantidadeTotal < 1) {
                $quantidadeTotal = 1;
            }
            $novoProgresso = (int) $cartao['progresso_atual'] + 1;
            $atingiuTotal = $novoProgresso >= $quantidadeTotal;
            $novoStatus = $atingiuTotal ? 'concluido' : 'aberto';
            $dataConclusao = $atingiuTotal ? date('Y-m-d H:i:s') : null;

            $db->executeStatement(
                'UPDATE cartoes_fidelidade_utilizador SET progresso_atual = ?, status = ?, data_conclusao = ? WHERE id = ?',
                [$novoProgresso, $novoStatus, $dataConclusao, $cartaoId],
                [\PDO::PARAM_INT, \PDO::PARAM_STR, \PDO::PARAM_STR, \PDO::PARAM_INT]
            );

            $row = $this->fetchCartaoCompleto($db, $cartaoId);
            $cartaoAtualizado = $row !== null ? $this->rowToCartaoResponse($row) : [
                'id' => $cartaoId,
                'progresso_atual' => $novoProgresso,
                'quantidade_total' => $quantidadeTotal,
                'status' => $novoStatus,
                'data_conclusao' => $dataConclusao,
            ];

            return $this->json($response, [
                'message' => $atingiuTotal ? 'Cartão concluído!' : 'Carimbo adicionado.',
                'cartao' => $cartaoAtualizado,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/cartoes-fidelidade/{id}/reiniciar
     * Reinicia um cartão expirado (novo ciclo: progresso 0, data_inicio e data_expiracao atualizados).
     */
    public function reiniciar(Request $request, Response $response, array $args): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $cartaoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($cartaoId <= 0) {
                return $this->json($response, ['message' => 'ID do cartão é obrigatório'], 400);
            }

            $db = Database::getConnection();
            $cartao = $db->fetchAssociative(
                'SELECT cf.id, cf.beneficio_id, cf.estabelecimento_id, cf.data_expiracao, cf.status
                FROM cartoes_fidelidade_utilizador cf
                WHERE cf.id = ?',
                [$cartaoId],
                [\PDO::PARAM_INT]
            );
            if ($cartao === false) {
                return $this->json($response, ['message' => 'Cartão não encontrado'], 404);
            }

            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [(int) $cartao['estabelecimento_id']],
                [\PDO::PARAM_INT]
            );
            if ($idUsuarioEstab === false || $idUsuarioEstab === null || (int) $idUsuarioEstab !== $userId) {
                return $this->json($response, ['message' => 'Sem permissão para reiniciar este cartão'], 403);
            }

            $statusEfetivo = $cartao['status'];
            if (!empty($cartao['data_expiracao']) && $cartao['data_expiracao'] < date('Y-m-d')) {
                $statusEfetivo = 'expirado';
            }
            if ($statusEfetivo !== 'expirado') {
                return $this->json($response, ['message' => 'Só pode reiniciar um cartão expirado'], 400);
            }

            $beneficio = $db->fetchAssociative(
                'SELECT data_fim FROM beneficios WHERE id = ?',
                [(int) $cartao['beneficio_id']],
                [\PDO::PARAM_INT]
            );
            $novaDataExpiracao = null;
            if ($beneficio !== false && !empty($beneficio['data_fim'])) {
                $novaDataExpiracao = (string) $beneficio['data_fim'];
            }

            $db->executeStatement(
                'UPDATE cartoes_fidelidade_utilizador SET progresso_atual = 0, status = ?, data_inicio = ?, data_expiracao = ?, data_conclusao = NULL WHERE id = ?',
                ['aberto', date('Y-m-d H:i:s'), $novaDataExpiracao, $cartaoId],
                [\PDO::PARAM_STR, \PDO::PARAM_STR, \PDO::PARAM_STR, \PDO::PARAM_INT]
            );

            $row = $this->fetchCartaoCompleto($db, $cartaoId);
            $cartaoAtualizado = $row !== null ? $this->rowToCartaoResponse($row) : ['id' => $cartaoId, 'status' => 'aberto', 'progresso_atual' => 0];

            return $this->json($response, [
                'message' => 'Cartão reiniciado com sucesso',
                'cartao' => $cartaoAtualizado,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function getUserId(Request $request): int
    {
        $user = $request->getAttribute('user');
        return (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchCartaoCompleto(\Doctrine\DBAL\Connection $db, int $cartaoId): ?array
    {
        $row = $db->fetchAssociative(
            'SELECT
                cf.id, cf.beneficio_id, cf.usuario_id, cf.estabelecimento_id, cf.progresso_atual, cf.status,
                cf.data_inicio, cf.data_expiracao, cf.data_conclusao, cf.created_at, cf.updated_at,
                b.quantidade_fidelidade AS quantidade_total, b.cartao_fidelidade_detalhes, b.item_oferta, b.data_fim AS beneficio_data_fim,
                u.nome AS nome_cliente, u.email AS email_cliente, u.titulo AS titulo_cliente,
                e.nome AS nome_estabelecimento
            FROM cartoes_fidelidade_utilizador cf
            INNER JOIN beneficios b ON b.id = cf.beneficio_id
            INNER JOIN usuarios u ON u.id = cf.usuario_id
            INNER JOIN estabelecimentos e ON e.id = cf.estabelecimento_id
            WHERE cf.id = ?',
            [$cartaoId],
            [\PDO::PARAM_INT]
        );
        return $row !== false ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function rowToCartaoResponse(array $row): array
    {
        $dataExpiracao = isset($row['data_expiracao']) && $row['data_expiracao'] !== null && $row['data_expiracao'] !== ''
            ? (string) $row['data_expiracao'] : null;
        $status = $row['status'] ?? 'aberto';
        if ($dataExpiracao !== null && $dataExpiracao < date('Y-m-d')) {
            $status = 'expirado';
        }

        $textoPremio = null;
        if (!empty($row['cartao_fidelidade_detalhes'])) {
            $textoPremio = (string) $row['cartao_fidelidade_detalhes'];
        } elseif (!empty($row['item_oferta'])) {
            $textoPremio = (string) $row['item_oferta'];
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'beneficio_id' => (int) ($row['beneficio_id'] ?? 0),
            'usuario_id' => (int) ($row['usuario_id'] ?? 0),
            'estabelecimento_id' => (int) ($row['estabelecimento_id'] ?? 0),
            'progresso_atual' => (int) ($row['progresso_atual'] ?? 0),
            'quantidade_total' => isset($row['quantidade_total']) && $row['quantidade_total'] !== null && $row['quantidade_total'] !== ''
                ? (int) $row['quantidade_total'] : 1,
            'status' => $status,
            'data_inicio' => isset($row['data_inicio']) && $row['data_inicio'] !== null ? (string) $row['data_inicio'] : null,
            'data_expiracao' => $dataExpiracao,
            'data_conclusao' => isset($row['data_conclusao']) && $row['data_conclusao'] !== null && $row['data_conclusao'] !== ''
                ? (string) $row['data_conclusao'] : null,
            'nome_cliente' => $row['nome_cliente'] ?? null,
            'email_cliente' => $row['email_cliente'] ?? null,
            'titulo_cliente' => $row['titulo_cliente'] ?? null,
            'nome_estabelecimento' => $row['nome_estabelecimento'] ?? null,
            'texto_premio' => $textoPremio,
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
