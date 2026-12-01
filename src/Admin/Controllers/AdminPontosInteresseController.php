<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminPontosInteresseController
{
    private array $writable = [
        'nome', 'morada', 'municipio', 'categoria', 'latitude', 'longitude',
        'telefone', 'email', 'segunda_feira', 'terca_feira', 'quarta_feira',
        'quinta_feira', 'sexta_feira', 'sabado', 'domingo', 'feriados',
        'foto_principal', 'fotos_secundarias', 'estacionamento',
        'animais_estimacao', 'bom_para_publico', 'status_id',
    ];

    private function scopeMunicipio(Request $request, array &$where, array &$params, ?int $forcedMunicipio = null): ?Response
    {
        $role = $request->getAttribute('admin_role');
        $mid = $request->getAttribute('admin_municipio_id');
        if ($role === 'municipio') {
            if (!$mid) {
                return AdminJson::error('Conta município sem município associado', 403);
            }
            $where[] = 'p.municipio = ?';
            $params[] = (int) $mid;
            if ($forcedMunicipio !== null && (int) $forcedMunicipio !== (int) $mid) {
                return AdminJson::error('Sem permissão para este município', 403);
            }
        }
        return null;
    }

    public function index(Request $request, Response $response): Response
    {
        [$page, $perPage, $offset, $q] = AdminJson::pageParams($request);
        $db = Database::getConnection();
        $where = ['1=1'];
        $params = [];
        if ($err = $this->scopeMunicipio($request, $where, $params)) {
            return $err;
        }

        if (!empty($q['q'])) {
            $where[] = '(p.nome LIKE ? OR p.morada LIKE ? OR p.email LIKE ?)';
            $like = '%' . $q['q'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($q['status_id']) && $q['status_id'] !== '') {
            $where[] = 'p.status_id = ?';
            $params[] = (int) $q['status_id'];
        }
        if ($request->getAttribute('admin_role') === 'super_admin' && isset($q['municipio']) && $q['municipio'] !== '') {
            $where[] = 'p.municipio = ?';
            $params[] = (int) $q['municipio'];
        }
        if (isset($q['categoria']) && $q['categoria'] !== '') {
            $where[] = 'p.categoria = ?';
            $params[] = (int) $q['categoria'];
        }

        $sqlWhere = implode(' AND ', $where);
        $total = (int) $db->fetchOne("SELECT COUNT(*) FROM pontos_interesse p WHERE $sqlWhere", $params);
        $limitSql = (int) $perPage;
        $offsetSql = (int) $offset;
        $rows = $db->fetchAllAssociative(
            "SELECT p.id, p.nome, p.morada, p.municipio, p.categoria, p.telefone, p.email, p.status_id,
                    p.latitude, p.longitude,
                    m.nome AS municipio_nome, c.nome AS categoria_nome, s.nome_status AS status_nome
             FROM pontos_interesse p
             LEFT JOIN municipios m ON m.id = p.municipio
             LEFT JOIN categorias c ON c.id = p.categoria
             LEFT JOIN status s ON s.id = p.status_id
             WHERE $sqlWhere
             ORDER BY p.id DESC
             LIMIT {$limitSql} OFFSET {$offsetSql}",
            $params
        );
        return AdminJson::ok(AdminJson::pagination($rows, $total, $page, $perPage));
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $row = $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id]);
        if (!$row) {
            return AdminJson::error('Ponto de interesse não encontrado', 404);
        }
        $where = ['1=1'];
        $params = [];
        if ($err = $this->scopeMunicipio($request, $where, $params, isset($row['municipio']) ? (int) $row['municipio'] : null)) {
            return $err;
        }
        if ($request->getAttribute('admin_role') === 'municipio'
            && (int) $row['municipio'] !== (int) $request->getAttribute('admin_municipio_id')) {
            return AdminJson::error('Sem permissão', 403);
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
        $data = $this->filterBody($body);
        $data['nome'] = $nome;
        if ($request->getAttribute('admin_role') === 'municipio') {
            $data['municipio'] = (int) $request->getAttribute('admin_municipio_id');
        }
        if (!isset($data['status_id'])) {
            $data['status_id'] = 16;
        }
        $db = Database::getConnection();
        $db->insert('pontos_interesse', $data);
        $id = (int) $db->lastInsertId();
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id])], 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $existing = $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id]);
        if (!$existing) {
            return AdminJson::error('Ponto de interesse não encontrado', 404);
        }
        if ($request->getAttribute('admin_role') === 'municipio'
            && (int) $existing['municipio'] !== (int) $request->getAttribute('admin_municipio_id')) {
            return AdminJson::error('Sem permissão', 403);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $data = $this->filterBody($body);
        if ($request->getAttribute('admin_role') === 'municipio') {
            $data['municipio'] = (int) $request->getAttribute('admin_municipio_id');
        }
        if ($data === []) {
            return AdminJson::error('Nada para atualizar', 422);
        }
        $db->update('pontos_interesse', $data, ['id' => $id]);
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id])]);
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
        $existing = $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id]);
        if (!$existing) {
            return AdminJson::error('Ponto de interesse não encontrado', 404);
        }
        if ($request->getAttribute('admin_role') === 'municipio'
            && (int) $existing['municipio'] !== (int) $request->getAttribute('admin_municipio_id')) {
            return AdminJson::error('Sem permissão', 403);
        }
        $db->update('pontos_interesse', ['status_id' => $statusId], ['id' => $id]);
        return AdminJson::ok(['data' => $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id])]);
    }

    public function destroy(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $existing = $db->fetchAssociative('SELECT * FROM pontos_interesse WHERE id = ?', [$id]);
        if (!$existing) {
            return AdminJson::error('Ponto de interesse não encontrado', 404);
        }
        if ($request->getAttribute('admin_role') === 'municipio'
            && (int) $existing['municipio'] !== (int) $request->getAttribute('admin_municipio_id')) {
            return AdminJson::error('Sem permissão', 403);
        }
        $db->delete('pontos_interesse', ['id' => $id]);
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
            if ($val === '' && in_array($field, ['municipio', 'categoria', 'latitude', 'longitude', 'status_id'], true)) {
                $data[$field] = null;
            } else {
                $data[$field] = $val;
            }
        }
        return $data;
    }
}
