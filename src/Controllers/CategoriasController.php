<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\Database;

/**
 * Listagem de categorias (tabela categorias). Requer JWT.
 * Body opcional: { "tipo": "estabelecimento" | "ponto_interesse" | "ambos" }. Omitir ou "ambos" = lista todos.
 */
class CategoriasController
{
    /**
     * POST /api/v1/categorias - Lista categorias, filtradas por tipo.
     * Requer Bearer JWT (AuthMiddleware).
     * Body: { "tipo": "estabelecimento" } só estabelecimentos; "ponto_interesse" só pontos de interesse; "ambos" ou omitir = todos.
     *
     * @return Response
     */
    public function list(Request $request, Response $response): Response
    {
        try {
            $body = $request->getParsedBody() ?? [];
            $tipo = isset($body['tipo']) ? trim((string) $body['tipo']) : 'ambos';
            $validTipos = ['estabelecimento', 'ponto_interesse', 'ambos'];
            if ($tipo !== '' && !in_array($tipo, $validTipos, true)) {
                return $this->json($response, [
                    'message' => 'tipo deve ser estabelecimento, ponto_interesse ou ambos',
                ], 400);
            }
            if ($tipo === '') {
                $tipo = 'ambos';
            }

            $db = Database::getConnection();
            $sql = 'SELECT id, nome, slug, tipo FROM categorias';
            $params = [];

            if ($tipo === 'estabelecimento' || $tipo === 'ponto_interesse') {
                $sql .= ' WHERE tipo = :tipo';
                $params['tipo'] = $tipo;
            }

            $sql .= ' ORDER BY id ASC';

            $rows = $params === []
                ? $db->fetchAllAssociative($sql)
                : $db->fetchAllAssociative($sql, $params);

            $categorias = array_map(
                fn (array $row) => [
                    'id' => (int) $row['id'],
                    'nome' => (string) $row['nome'],
                    'slug' => $row['slug'] !== null ? (string) $row['slug'] : null,
                    'tipo' => (string) $row['tipo'],
                ],
                $rows
            );

            return $this->json($response, ['categorias' => $categorias], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
