<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminGerentesController
{
    public function index(Request $request, Response $response): Response
    {
        [$page, $perPage, $offset, $q] = AdminJson::pageParams($request);
        $db = Database::getConnection();
        $where = ['e.id_usuario IS NOT NULL'];
        $params = [];

        if (!empty($q['q'])) {
            $where[] = '(e.nome LIKE ? OR u.nome LIKE ? OR u.email LIKE ?)';
            $like = '%' . $q['q'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($q['gerente_status_id']) && $q['gerente_status_id'] !== '') {
            $where[] = 'e.gerente_status_id = ?';
            $params[] = (int) $q['gerente_status_id'];
        }
        if (isset($q['municipio_id']) && $q['municipio_id'] !== '') {
            $where[] = 'e.municipio_id = ?';
            $params[] = (int) $q['municipio_id'];
        }

        $sqlWhere = implode(' AND ', $where);
        $total = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM estabelecimentos e
             INNER JOIN usuarios u ON u.id = e.id_usuario
             WHERE $sqlWhere",
            $params
        );
        $limitSql = (int) $perPage;
        $offsetSql = (int) $offset;
        $rows = $db->fetchAllAssociative(
            "SELECT e.id AS estabelecimento_id, e.nome AS estabelecimento_nome, e.municipio_id,
                    e.gerente_status_id, e.id_usuario AS usuario_id,
                    u.nome AS usuario_nome, u.email AS usuario_email, u.ativo AS usuario_ativo,
                    m.nome AS municipio_nome, s.nome_status AS gerente_status_nome
             FROM estabelecimentos e
             INNER JOIN usuarios u ON u.id = e.id_usuario
             LEFT JOIN municipios m ON m.id = e.municipio_id
             LEFT JOIN status s ON s.id = e.gerente_status_id
             WHERE $sqlWhere
             ORDER BY e.id DESC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            $params
        );
        return AdminJson::ok(AdminJson::pagination($rows, $total, $page, $perPage));
    }

    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        $estabId = (int) ($args['estabelecimento_id'] ?? 0);
        $body = (array) ($request->getParsedBody() ?? []);
        $statusId = (int) ($body['gerente_status_id'] ?? 0);
        if ($statusId <= 0) {
            return AdminJson::error('gerente_status_id obrigatório', 422);
        }
        $db = Database::getConnection();
        $row = $db->fetchAssociative(
            'SELECT id, id_usuario FROM estabelecimentos WHERE id = ?',
            [$estabId]
        );
        if (!$row || !$row['id_usuario']) {
            return AdminJson::error('Vínculo de gerente não encontrado', 404);
        }
        $db->update('estabelecimentos', ['gerente_status_id' => $statusId], ['id' => $estabId]);
        return AdminJson::ok([
            'data' => $db->fetchAssociative(
                'SELECT id, nome, id_usuario, gerente_status_id FROM estabelecimentos WHERE id = ?',
                [$estabId]
            ),
        ]);
    }

    public function destroy(Request $request, Response $response, array $args): Response
    {
        $estabId = (int) ($args['estabelecimento_id'] ?? 0);
        $db = Database::getConnection();
        $row = $db->fetchAssociative('SELECT id, id_usuario FROM estabelecimentos WHERE id = ?', [$estabId]);
        if (!$row || !$row['id_usuario']) {
            return AdminJson::error('Vínculo de gerente não encontrado', 404);
        }
        $db->update('estabelecimentos', [
            'id_usuario' => null,
            'gerente_status_id' => null,
        ], ['id' => $estabId]);
        return AdminJson::ok(['ok' => true]);
    }
}
