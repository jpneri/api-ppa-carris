<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminEstabelecimentosController
{
    private array $writable = [
        'nome', 'morada', 'municipio_id', 'categoria_id', 'latitude', 'longitude',
        'telefone', 'email', 'descricao', 'faixa_preco', 'reservas_pela_app',
        'horario_segunda', 'horario_terca', 'horario_quarta', 'horario_quinta',
        'horario_sexta', 'horario_sabado', 'horario_domingo', 'horario_feriados',
        'acessibilidade', 'opcoes_servico', 'pagamentos', 'estacionamento',
        'comodidades', 'animais_estimacao', 'opcoes_menu', 'bom_para_publico',
        'status_id', 'id_usuario', 'gerente_status_id',
    ];

    public function index(Request $request, Response $response): Response
    {
        [$page, $perPage, $offset, $q] = AdminJson::pageParams($request);
        $db = Database::getConnection();
        $where = ['1=1'];
        $params = [];

        if (!empty($q['q'])) {
            $where[] = '(e.nome LIKE ? OR e.morada LIKE ? OR e.email LIKE ?)';
            $like = '%' . $q['q'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($q['status_id']) && $q['status_id'] !== '') {
            $where[] = 'e.status_id = ?';
            $params[] = (int) $q['status_id'];
        }
        if (isset($q['municipio_id']) && $q['municipio_id'] !== '') {
            $where[] = 'e.municipio_id = ?';
            $params[] = (int) $q['municipio_id'];
        }
        if (isset($q['categoria_id']) && $q['categoria_id'] !== '') {
            $where[] = 'e.categoria_id = ?';
            $params[] = (int) $q['categoria_id'];
        }
        if (($q['tem_gerente'] ?? '') === '1') {
            $where[] = 'e.id_usuario IS NOT NULL';
        } elseif (($q['tem_gerente'] ?? '') === '0') {
            $where[] = 'e.id_usuario IS NULL';
        }
        if (isset($q['gerente_status_id']) && $q['gerente_status_id'] !== '') {
            $where[] = 'e.gerente_status_id = ?';
            $params[] = (int) $q['gerente_status_id'];
        }

        $sqlWhere = implode(' AND ', $where);
        $total = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM estabelecimentos e WHERE $sqlWhere",
            $params
        );
        $limitSql = (int) $perPage;
        $offsetSql = (int) $offset;
        $rows = $db->fetchAllAssociative(
            "SELECT e.id, e.nome, e.morada, e.municipio_id, e.categoria_id, e.telefone, e.email,
                    e.status_id, e.id_usuario, e.gerente_status_id, e.latitude, e.longitude, e.descricao,
                    m.nome AS municipio_nome, c.nome AS categoria_nome,
                    s.nome_status AS status_nome, sg.nome_status AS gerente_status_nome,
                    u.nome AS gerente_nome
             FROM estabelecimentos e
             LEFT JOIN municipios m ON m.id = e.municipio_id
             LEFT JOIN categorias c ON c.id = e.categoria_id
             LEFT JOIN status s ON s.id = e.status_id
             LEFT JOIN status sg ON sg.id = e.gerente_status_id
             LEFT JOIN usuarios u ON u.id = e.id_usuario
             WHERE $sqlWhere
             ORDER BY e.id DESC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            $params
        );

        return AdminJson::ok(AdminJson::pagination($rows, $total, $page, $perPage));
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $row = $db->fetchAssociative('SELECT * FROM estabelecimentos WHERE id = ?', [$id]);
        if (!$row) {
            return AdminJson::error('Estabelecimento não encontrado', 404);
        }
        return AdminJson::ok(['data' => $row]);
    }

    public function store(Request $request, Response $response): Response
    {
        $body = (array) ($request->getParsedBody() ?? []);
        $nome = trim((string) ($body['nome'] ?? ''));
        if ($nome === '') {
            return AdminJson::error('Nome é obrigatório', 422);
        }
        $db = Database::getConnection();
        $data = $this->filterBody($body);
        $data['nome'] = $nome;
        if (!isset($data['status_id'])) {
            $data['status_id'] = 16;
        }
        $db->insert('estabelecimentos', $data);
        $id = (int) $db->lastInsertId();
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM estabelecimentos WHERE id = ?', [$id])], 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $existing = $db->fetchAssociative('SELECT id FROM estabelecimentos WHERE id = ?', [$id]);
        if (!$existing) {
            return AdminJson::error('Estabelecimento não encontrado', 404);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $data = $this->filterBody($body);
        if ($data === []) {
            return AdminJson::error('Nada para atualizar', 422);
        }
        $db->update('estabelecimentos', $data, ['id' => $id]);
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM estabelecimentos WHERE id = ?', [$id])]);
    }

    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $body = (array) ($request->getParsedBody() ?? []);
        $statusId = (int) ($body['status_id'] ?? 0);
        if ($statusId <= 0) {
            return AdminJson::error('status_id obrigatório', 422);
        }
        $db = Database::getConnection();
        if (!$db->fetchOne('SELECT id FROM estabelecimentos WHERE id = ?', [$id])) {
            return AdminJson::error('Estabelecimento não encontrado', 404);
        }
        $db->update('estabelecimentos', ['status_id' => $statusId], ['id' => $id]);
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM estabelecimentos WHERE id = ?', [$id])]);
    }

    public function destroy(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        if (!$db->fetchOne('SELECT id FROM estabelecimentos WHERE id = ?', [$id])) {
            return AdminJson::error('Estabelecimento não encontrado', 404);
        }
        $db->delete('estabelecimentos', ['id' => $id]);
        return AdminJson::ok(['ok' => true]);
    }

    private function filterBody(array $body): array
    {
        $data = [];
        foreach ($this->writable as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            $val = $body[$field];
            if ($val === '' && in_array($field, ['municipio_id', 'categoria_id', 'latitude', 'longitude', 'status_id', 'id_usuario', 'gerente_status_id'], true)) {
                $data[$field] = null;
            } else {
                $data[$field] = $val;
            }
        }
        return $data;
    }
}
