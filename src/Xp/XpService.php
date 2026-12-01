<?php

declare(strict_types=1);

namespace PpaCarris\Api\Xp;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Serviço de XP: saldo, transações, adicionar e remover pontos.
 * Contrato por referencia_tipo_id (FK xp_referencia_tipo); sem slug/origem.
 */
class XpService
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Retorna o saldo atual de XP do utilizador (soma das transações).
     */
    public function getSaldo(int $userId): int
    {
        $row = $this->db->fetchOne(
            'SELECT COALESCE(SUM(pontos), 0) AS saldo FROM user_xp_transactions WHERE user_id = ?',
            [$userId]
        );
        return (int) $row;
    }

    /**
     * Retorna a quantidade de transações do utilizador para um dado tipo (por id).
     */
    public function getContagemPorReferenciaTipoId(int $userId, int $referenciaTipoId): int
    {
        $count = $this->db->fetchOne(
            'SELECT COUNT(*) FROM user_xp_transactions WHERE user_id = ? AND referencia_tipo_id = ?',
            [$userId, $referenciaTipoId]
        );
        return (int) $count;
    }

    /**
     * Verifica se referencia_tipo_id existe em xp_referencia_tipo.
     */
    public function existeReferenciaTipo(int $referenciaTipoId): bool
    {
        $id = $this->db->fetchOne(
            'SELECT id FROM xp_referencia_tipo WHERE id = ?',
            [$referenciaTipoId]
        );
        return $id !== false;
    }

    /**
     * Lista as transações do utilizador (mais recentes primeiro), com paginação.
     *
     * @return array{transacoes: list<array>, total: int}
     */
    public function getTransacoes(int $userId, int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM user_xp_transactions WHERE user_id = ?',
            [$userId]
        );

        $rows = $this->db->fetchAllAssociative(
            'SELECT id, user_id, pontos, referencia_tipo_id, referencia_entidade_id, created_at
             FROM user_xp_transactions
             WHERE user_id = ?
             ORDER BY created_at DESC
             LIMIT ? OFFSET ?',
            [$userId, $perPage, $offset],
            [\PDO::PARAM_INT, \PDO::PARAM_INT, \PDO::PARAM_INT]
        );

        $transacoes = array_map(function (array $row) {
            return [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'pontos' => (int) $row['pontos'],
                'referencia_tipo_id' => $row['referencia_tipo_id'] !== null ? (int) $row['referencia_tipo_id'] : null,
                'referencia_entidade_id' => $row['referencia_entidade_id'] !== null ? (int) $row['referencia_entidade_id'] : null,
                'created_at' => (string) $row['created_at'],
            ];
        }, $rows);

        return ['transacoes' => $transacoes, 'total' => $total];
    }

    /**
     * Adiciona pontos ao utilizador (crédito).
     *
     * @param int $userId
     * @param int $pontos Valor positivo
     * @param int $referenciaTipoId FK xp_referencia_tipo.id (obrigatório)
     * @param int|null $referenciaEntidadeId Opcional (ex.: id da indicação quando tipo = user_indication)
     * @return array{saldo_atual: int}
     */
    public function adicionar(
        int $userId,
        int $pontos,
        int $referenciaTipoId,
        ?int $referenciaEntidadeId = null
    ): array {
        if ($pontos <= 0) {
            throw new \Exception('Pontos devem ser um inteiro positivo.', 400);
        }
        if (!$this->existeReferenciaTipo($referenciaTipoId)) {
            throw new \Exception('referencia_tipo_id inválido. O tipo não existe em xp_referencia_tipo.', 400);
        }

        $this->db->insert('user_xp_transactions', [
            'user_id' => $userId,
            'pontos' => $pontos,
            'referencia_tipo_id' => $referenciaTipoId,
            'referencia_entidade_id' => $referenciaEntidadeId,
        ], [
            'user_id' => \PDO::PARAM_INT,
            'pontos' => \PDO::PARAM_INT,
            'referencia_tipo_id' => \PDO::PARAM_INT,
            'referencia_entidade_id' => \PDO::PARAM_INT,
        ]);

        $saldoAtual = $this->getSaldo($userId);
        return ['saldo_atual' => $saldoAtual];
    }

    /**
     * Remove pontos do utilizador (débito). Não permite saldo negativo.
     *
     * @param int $userId
     * @param int $pontos Valor positivo (será gravado como negativo)
     * @param int $referenciaTipoId FK xp_referencia_tipo.id
     * @param int|null $referenciaEntidadeId Opcional
     * @return array{saldo_atual: int}
     */
    public function remover(
        int $userId,
        int $pontos,
        int $referenciaTipoId,
        ?int $referenciaEntidadeId = null
    ): array {
        if ($pontos <= 0) {
            throw new \Exception('Pontos a remover devem ser um inteiro positivo.', 400);
        }
        if (!$this->existeReferenciaTipo($referenciaTipoId)) {
            throw new \Exception('referencia_tipo_id inválido. O tipo não existe em xp_referencia_tipo.', 400);
        }

        $saldoAtual = $this->getSaldo($userId);
        if ($saldoAtual < $pontos) {
            throw new \Exception('Saldo insuficiente. Saldo atual: ' . $saldoAtual . '.', 400);
        }

        $this->db->insert('user_xp_transactions', [
            'user_id' => $userId,
            'pontos' => -$pontos,
            'referencia_tipo_id' => $referenciaTipoId,
            'referencia_entidade_id' => $referenciaEntidadeId,
        ], [
            'user_id' => \PDO::PARAM_INT,
            'pontos' => \PDO::PARAM_INT,
            'referencia_tipo_id' => \PDO::PARAM_INT,
            'referencia_entidade_id' => \PDO::PARAM_INT,
        ]);

        $saldoAtual = $this->getSaldo($userId);
        return ['saldo_atual' => $saldoAtual];
    }

    /**
     * Lista elementos do percurso semanal (xp_referencia_tipo com ordem > 0), ordenados por ordem.
     *
     * @return list<array{id: int, label: string, pontos: int, ordem: int}>
     */
    public function getElementosPercursoSemanal(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, label, pontos, ordem FROM xp_referencia_tipo WHERE ordem > 0 ORDER BY ordem ASC'
        );
        return array_map(function (array $row) {
            return [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'pontos' => (int) $row['pontos'],
                'ordem' => (int) $row['ordem'],
            ];
        }, $rows);
    }

    /**
     * Retorna os referencia_tipo_id que o utilizador já completou na semana atual (ISO).
     *
     * @return list<int>
     */
    public function getConcluidosSemanaAtual(int $userId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT DISTINCT referencia_tipo_id FROM user_xp_transactions
             WHERE user_id = ? AND referencia_tipo_id IS NOT NULL
             AND created_at >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
             AND created_at < DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY)
             ORDER BY referencia_tipo_id',
            [$userId]
        );
        return array_map(fn (array $row) => (int) $row['referencia_tipo_id'], $rows);
    }

    /**
     * Dados para o card de perfil: saldo, próximo marco e título (níveis por faixa de XP).
     *
     * @return array{saldo: int, proximo_marco: int, titulo: string}
     */
    public function getNivel(int $userId): array
    {
        $saldo = $this->getSaldo($userId);
        $niveis = [
            0 => ['titulo' => 'Iniciante', 'proximo_marco' => 500],
            500 => ['titulo' => 'Caçador de Recompensas', 'proximo_marco' => 2000],
            2000 => ['titulo' => 'Explorador', 'proximo_marco' => 5000],
            5000 => ['titulo' => 'Mestre', 'proximo_marco' => 10000],
            10000 => ['titulo' => 'Lenda', 'proximo_marco' => 10000],
        ];
        $titulo = 'Iniciante';
        $proximoMarco = 500;
        foreach ($niveis as $limite => $info) {
            if ($saldo >= $limite) {
                $titulo = $info['titulo'];
                $proximoMarco = $info['proximo_marco'];
            }
        }
        return [
            'saldo' => $saldo,
            'proximo_marco' => $proximoMarco,
            'titulo' => $titulo,
        ];
    }
}
