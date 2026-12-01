<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminAdministradoresController
{
    public function index(Request $request, Response $response): Response
    {
        [$page, $perPage, $offset, $q] = AdminJson::pageParams($request);
        $db = Database::getConnection();
        $where = ["role = 'super_admin'"];
        $params = [];
        if (!empty($q['q'])) {
            $where[] = '(nome LIKE ? OR email LIKE ?)';
            $like = '%' . $q['q'] . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (isset($q['ativo']) && $q['ativo'] !== '') {
            $where[] = 'ativo = ?';
            $params[] = (int) $q['ativo'];
        }
        $sqlWhere = implode(' AND ', $where);
        $total = (int) $db->fetchOne("SELECT COUNT(*) FROM admin_users WHERE $sqlWhere", $params);
        $limitSql = (int) $perPage;
        $offsetSql = (int) $offset;
        $rows = $db->fetchAllAssociative(
            "SELECT id, nome, email, role, ativo, created_at, last_login_at
             FROM admin_users WHERE $sqlWhere ORDER BY id DESC LIMIT {$limitSql} OFFSET {$offsetSql}",
            $params
        );
        foreach ($rows as &$r) {
            $r['ativo'] = (int) $r['ativo'] === 1;
        }
        return AdminJson::ok(AdminJson::pagination($rows, $total, $page, $perPage));
    }

    public function store(Request $request, Response $response): Response
    {
        $body = (array) ($request->getParsedBody() ?? []);
        $nome = trim((string) ($body['nome'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? $body['senha'] ?? '');
        if ($nome === '' || $email === '' || $password === '') {
            return AdminJson::error('nome, email e password são obrigatórios', 422);
        }
        $db = Database::getConnection();
        if ($db->fetchOne('SELECT id FROM admin_users WHERE email = ?', [$email])) {
            return AdminJson::error('Email já em uso', 409);
        }
        $db->insert('admin_users', [
            'nome' => $nome,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'role' => 'super_admin',
            'municipio_id' => null,
            'ativo' => isset($body['ativo']) ? ((int) $body['ativo'] ? 1 : 0) : 1,
        ]);
        $id = (int) $db->lastInsertId();
        return AdminJson::ok(['data' => $this->publicRow($db, $id)], 201);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $db = Database::getConnection();
        $row = $db->fetchAssociative("SELECT * FROM admin_users WHERE id = ? AND role = 'super_admin'", [$id]);
        if (!$row) {
            return AdminJson::error('Administrador não encontrado', 404);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $data = [];
        if (isset($body['nome'])) {
            $data['nome'] = trim((string) $body['nome']);
        }
        if (isset($body['email'])) {
            $email = trim((string) $body['email']);
            $exists = $db->fetchOne('SELECT id FROM admin_users WHERE email = ? AND id != ?', [$email, $id]);
            if ($exists) {
                return AdminJson::error('Email já em uso', 409);
            }
            $data['email'] = $email;
        }
        if (!empty($body['password']) || !empty($body['senha'])) {
            $data['password_hash'] = password_hash((string) ($body['password'] ?? $body['senha']), PASSWORD_BCRYPT);
        }
        if (isset($body['ativo'])) {
            $data['ativo'] = (int) $body['ativo'] ? 1 : 0;
        }
        if ($data === []) {
            return AdminJson::error('Nada para atualizar', 422);
        }
        $db->update('admin_users', $data, ['id' => $id]);
        return AdminJson::ok(['data' => $this->publicRow($db, $id)]);
    }

    public function toggleAtivo(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $selfId = (int) $request->getAttribute('admin_id');
        if ($id === $selfId) {
            return AdminJson::error('Não pode desativar a sua própria conta', 422);
        }
        $db = Database::getConnection();
        $row = $db->fetchAssociative("SELECT * FROM admin_users WHERE id = ? AND role = 'super_admin'", [$id]);
        if (!$row) {
            return AdminJson::error('Administrador não encontrado', 404);
        }
        $body = (array) ($request->getParsedBody() ?? []);
        $ativo = array_key_exists('ativo', $body) ? ((int) $body['ativo'] ? 1 : 0) : (1 - (int) $row['ativo']);
        $db->update('admin_users', ['ativo' => $ativo], ['id' => $id]);
        return AdminJson::ok(['data' => $this->publicRow($db, $id)]);
    }

    public function destroy(Request $request, Response $response, array $args): Response
    {
        $id = (int) ($args['id'] ?? 0);
        $selfId = (int) $request->getAttribute('admin_id');
        if ($id === $selfId) {
            return AdminJson::error('Não pode apagar a sua própria conta', 422);
        }
        $db = Database::getConnection();
        $row = $db->fetchAssociative("SELECT id FROM admin_users WHERE id = ? AND role = 'super_admin'", [$id]);
        if (!$row) {
            return AdminJson::error('Administrador não encontrado', 404);
        }
        $db->delete('admin_users', ['id' => $id]);
        return AdminJson::ok(['ok' => true]);
    }

    private function publicRow($db, int $id): array
    {
        $r = $db->fetchAssociative(
            'SELECT id, nome, email, role, ativo, created_at, last_login_at FROM admin_users WHERE id = ?',
            [$id]
        );
        $r['ativo'] = (int) $r['ativo'] === 1;
        return $r;
    }
}
