<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminMetaController
{
    public function municipios(Request $request, Response $response): Response
    {
        $db = Database::getConnection();
        $rows = $db->fetchAllAssociative('SELECT id, nome FROM municipios ORDER BY nome ASC');
        return AdminJson::ok(['data' => $rows]);
    }

    public function categorias(Request $request, Response $response): Response
    {
        $tipo = trim((string) ($request->getQueryParams()['tipo'] ?? ''));
        $db = Database::getConnection();
        if ($tipo !== '' && in_array($tipo, ['estabelecimento', 'ponto_interesse'], true)) {
            $rows = $db->fetchAllAssociative(
                'SELECT id, nome, slug, tipo FROM categorias WHERE tipo = ? ORDER BY nome ASC',
                [$tipo]
            );
        } else {
            $rows = $db->fetchAllAssociative('SELECT id, nome, slug, tipo FROM categorias ORDER BY tipo, nome');
        }
        return AdminJson::ok(['data' => $rows]);
    }

    public function status(Request $request, Response $response): Response
    {
        $categoria = trim((string) ($request->getQueryParams()['categoria'] ?? ''));
        $db = Database::getConnection();
        if ($categoria !== '') {
            $rows = $db->fetchAllAssociative(
                'SELECT id, categoria, nome_status, descricao FROM status WHERE categoria = ? ORDER BY id',
                [$categoria]
            );
        } else {
            $rows = $db->fetchAllAssociative(
                'SELECT id, categoria, nome_status, descricao FROM status ORDER BY categoria, id'
            );
        }
        return AdminJson::ok(['data' => $rows]);
    }
}
