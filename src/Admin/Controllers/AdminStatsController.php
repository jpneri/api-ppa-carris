<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Admin\Support\AdminJson;
use PpaCarris\Api\Config\Database;

class AdminStatsController
{
    public function dashboard(Request $request, Response $response): Response
    {
        $role = $request->getAttribute('admin_role');
        $municipioId = $request->getAttribute('admin_municipio_id');
        $db = Database::getConnection();

        if ($role === 'municipio') {
            $mid = (int) $municipioId;
            $totalPois = (int) $db->fetchOne(
                'SELECT COUNT(*) FROM pontos_interesse WHERE municipio = ?',
                [$mid]
            );
            $byStatus = $db->fetchAllAssociative(
                'SELECT s.nome_status AS status, COUNT(p.id) AS total
                 FROM pontos_interesse p
                 LEFT JOIN status s ON s.id = p.status_id
                 WHERE p.municipio = ?
                 GROUP BY p.status_id, s.nome_status
                 ORDER BY total DESC',
                [$mid]
            );
            $recent = $db->fetchAllAssociative(
                'SELECT id, nome, status_id FROM pontos_interesse WHERE municipio = ? ORDER BY id DESC LIMIT 8',
                [$mid]
            );
            return AdminJson::ok([
                'role' => 'municipio',
                'cards' => [
                    'pois_total' => $totalPois,
                ],
                'pois_por_status' => $byStatus,
                'pois_recentes' => $recent,
            ]);
        }

        $estab = (int) $db->fetchOne('SELECT COUNT(*) FROM estabelecimentos');
        $pois = (int) $db->fetchOne('SELECT COUNT(*) FROM pontos_interesse');
        $users = (int) $db->fetchOne('SELECT COUNT(*) FROM usuarios');
        $usersAtivos = (int) $db->fetchOne('SELECT COUNT(*) FROM usuarios WHERE ativo = 1');
        $gerentesPendentes = (int) $db->fetchOne(
            'SELECT COUNT(*) FROM estabelecimentos WHERE id_usuario IS NOT NULL AND gerente_status_id = 9'
        );
        $contasMunicipio = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM admin_users WHERE role = 'municipio' AND ativo = 1"
        );
        $estabStatus = $db->fetchAllAssociative(
            'SELECT s.nome_status AS status, COUNT(e.id) AS total
             FROM estabelecimentos e
             LEFT JOIN status s ON s.id = e.status_id
             GROUP BY e.status_id, s.nome_status
             ORDER BY total DESC'
        );

        return AdminJson::ok([
            'role' => 'super_admin',
            'cards' => [
                'estabelecimentos' => $estab,
                'pontos_interesse' => $pois,
                'utilizadores' => $users,
                'utilizadores_ativos' => $usersAtivos,
                'gerentes_pendentes' => $gerentesPendentes,
                'contas_municipio_ativas' => $contasMunicipio,
            ],
            'estabelecimentos_por_status' => $estabStatus,
        ]);
    }

    public function utilizadores(Request $request, Response $response): Response
    {
        if ($request->getAttribute('admin_role') !== 'super_admin') {
            return AdminJson::error('Acesso restrito', 403, 'forbidden');
        }
        $db = Database::getConnection();

        $total = (int) $db->fetchOne('SELECT COUNT(*) FROM usuarios');
        $ativos = (int) $db->fetchOne('SELECT COUNT(*) FROM usuarios WHERE ativo = 1');
        $inativos = $total - $ativos;
        $comLogin = (int) $db->fetchOne('SELECT COUNT(*) FROM usuarios WHERE last_login_at IS NOT NULL');
        $onboarding = $db->fetchAllAssociative(
            'SELECT COALESCE(onboarding_status, \'NULL\') AS status, COUNT(*) AS total
             FROM user_preferences GROUP BY onboarding_status'
        );
        $ticketsAtivos = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM user_xp_tickets WHERE estado = 'ativo'"
        );
        $xpTransacoes = (int) $db->fetchOne('SELECT COUNT(*) FROM user_xp_transactions');
        $favoritos = (int) $db->fetchOne('SELECT COUNT(*) FROM favoritos');
        $reservas = $db->fetchAllAssociative(
            'SELECT status, COUNT(*) AS total FROM reservas GROUP BY status'
        );

        return AdminJson::ok([
            'utilizadores' => [
                'total' => $total,
                'ativos' => $ativos,
                'inativos' => $inativos,
                'com_login' => $comLogin,
            ],
            'onboarding' => $onboarding,
            'xp' => [
                'tickets_ativos' => $ticketsAtivos,
                'transacoes' => $xpTransacoes,
            ],
            'favoritos_total' => $favoritos,
            'reservas_por_status' => $reservas,
        ]);
    }
}
