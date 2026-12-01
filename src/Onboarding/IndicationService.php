<?php

declare(strict_types=1);

namespace PpaCarris\Api\Onboarding;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Serviço de indicações do utilizador durante o onboarding.
 * A tabela user_indications tem uma linha por user, com colunas local_id_1/2/3 e status_1/2/3.
 */
class IndicationService
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Confirma uma indicação do utilizador durante o onboarding.
     * Atualiza a linha única do user: local_id_N e status_N = 'Completado'.
     *
     * @param int $userId ID do utilizador
     * @param int $localId ID do estabelecimento indicado
     * @param int $ordem Ordem da indicação (1, 2 ou 3)
     * @return array{next_step: int|null, completed: bool}
     * @throws \Exception se a ordem for inválida ou o estabelecimento não existir
     */
    public function confirmIndication(int $userId, int $localId, int $ordem): array
    {
        if ($ordem < 1 || $ordem > 3) {
            throw new \Exception('Ordem inválida. Deve ser 1, 2 ou 3.', 400);
        }

        $local = $this->db->fetchAssociative('SELECT id FROM estabelecimentos WHERE id = ?', [$localId]);
        if (!$local) {
            throw new \Exception('Estabelecimento não encontrado.', 404);
        }

        $colLocal = 'local_id_' . $ordem;
        $colStatus = 'status_' . $ordem;

        $existing = $this->db->fetchAssociative(
            'SELECT user_id FROM user_indications WHERE user_id = ?',
            [$userId]
        );

        if ($existing) {
            $this->db->executeStatement(
                "UPDATE user_indications SET {$colLocal} = ?, {$colStatus} = 'Completado' WHERE user_id = ?",
                [$localId, $userId]
            );
        } else {
            $defaults = [
                'local_id_1' => null, 'local_id_2' => null, 'local_id_3' => null,
                'status_1' => 'Incompleto', 'status_2' => 'Incompleto', 'status_3' => 'Incompleto',
            ];
            $defaults[$colLocal] = $localId;
            $defaults[$colStatus] = 'Completado';

            $this->db->executeStatement(
                'INSERT INTO user_indications (user_id, local_id_1, local_id_2, local_id_3, status_1, status_2, status_3) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $defaults['local_id_1'],
                    $defaults['local_id_2'],
                    $defaults['local_id_3'],
                    $defaults['status_1'],
                    $defaults['status_2'],
                    $defaults['status_3'],
                ]
            );
        }

        $nextStep = $ordem + 1;
        $completed = false;

        if ($ordem === 3) {
            $this->db->executeStatement(
                "UPDATE user_preferences 
                 SET onboarding_step = 3, onboarding_status = 'Completado' 
                 WHERE user_id = ?",
                [$userId]
            );
            $completed = true;
            $nextStep = null;
        } else {
            $this->db->executeStatement(
                'UPDATE user_preferences SET onboarding_step = ? WHERE user_id = ?',
                [$nextStep, $userId]
            );
        }

        return [
            'next_step' => $nextStep,
            'completed' => $completed,
        ];
    }

    /**
     * Atualiza o status de uma indicação por ordem_fluxo (1, 2 ou 3).
     * Trabalha na linha única do user: atualiza status_N.
     * 'Incompleto': upsert (cria linha se não existir com status_N = Incompleto).
     * 'Completado': apenas UPDATE; 404 se não existir linha.
     *
     * @param int $userId
     * @param int $ordemFluxo 1, 2 ou 3
     * @param string $status 'Incompleto' ou 'Completado'
     */
    public function updateIndicationStatus(int $userId, int $ordemFluxo, string $status): void
    {
        if ($ordemFluxo < 1 || $ordemFluxo > 3) {
            throw new \Exception('ordem_fluxo deve ser 1, 2 ou 3.', 400);
        }
        $allowed = ['Incompleto', 'Completado'];
        if (!in_array($status, $allowed, true)) {
            throw new \Exception('status inválido. Valores permitidos: ' . implode(', ', $allowed) . '.', 400);
        }

        $colStatus = 'status_' . $ordemFluxo;

        if ($status === 'Incompleto') {
            $existing = $this->db->fetchAssociative(
                'SELECT user_id FROM user_indications WHERE user_id = ?',
                [$userId]
            );
            if ($existing) {
                $this->db->executeStatement(
                    "UPDATE user_indications SET {$colStatus} = ? WHERE user_id = ?",
                    [$status, $userId]
                );
            } else {
                $this->db->executeStatement(
                    'INSERT INTO user_indications (user_id, status_1, status_2, status_3) VALUES (?, ?, ?, ?)',
                    [$userId, 'Incompleto', 'Incompleto', 'Incompleto']
                );
            }
            return;
        }

        // status === 'Completado': apenas UPDATE
        $affected = $this->db->executeStatement(
            "UPDATE user_indications SET {$colStatus} = ? WHERE user_id = ?",
            [$status, $userId]
        );

        if ($affected === 0) {
            throw new \Exception('Indicação não encontrada para este utilizador e ordem_fluxo.', 404);
        }
    }

    /**
     * Lista as indicações do utilizador (3 itens: ordem_fluxo 1, 2, 3).
     * Lê a linha única do user e devolve array com local_id_N e status_N.
     * id sintético = user_id * 10 + ordem_fluxo para compatibilidade com a API.
     *
     * @return list<array{id: int, user_id: int, local_id: int|null, ordem_fluxo: int, status: string|null, created_at: string}>
     */
    public function getIndicationsByUserId(int $userId): array
    {
        $row = $this->db->fetchAssociative(
            'SELECT user_id, local_id_1, local_id_2, local_id_3, status_1, status_2, status_3, created_at FROM user_indications WHERE user_id = ?',
            [$userId]
        );

        if (!$row) {
            return [
                $this->buildIndicationItem($userId, 1, null, 'Incompleto', ''),
                $this->buildIndicationItem($userId, 2, null, 'Incompleto', ''),
                $this->buildIndicationItem($userId, 3, null, 'Incompleto', ''),
            ];
        }

        $createdAt = isset($row['created_at']) && $row['created_at'] !== null ? (string) $row['created_at'] : '';

        return [
            $this->buildIndicationItem($userId, 1, $row['local_id_1'] ?? null, $row['status_1'] ?? 'Incompleto', $createdAt),
            $this->buildIndicationItem($userId, 2, $row['local_id_2'] ?? null, $row['status_2'] ?? 'Incompleto', $createdAt),
            $this->buildIndicationItem($userId, 3, $row['local_id_3'] ?? null, $row['status_3'] ?? 'Incompleto', $createdAt),
        ];
    }

    /**
     * @param int $userId
     * @param int $ordemFluxo 1, 2 ou 3
     * @param mixed $localId valor da coluna local_id_N (int|null)
     * @param string $status valor da coluna status_N
     * @param string $createdAt
     * @return array{id: int, user_id: int, local_id: int|null, ordem_fluxo: int, status: string|null, created_at: string}
     */
    private function buildIndicationItem(int $userId, int $ordemFluxo, $localId, string $status, string $createdAt): array
    {
        $localIdInt = null;
        if (isset($localId) && $localId !== null && $localId !== '') {
            $localIdInt = (int) $localId;
        }
        $statusStr = $status !== null && $status !== '' ? (string) $status : null;

        return [
            'id' => $userId * 10 + $ordemFluxo,
            'user_id' => $userId,
            'local_id' => $localIdInt,
            'ordem_fluxo' => $ordemFluxo,
            'status' => $statusStr,
            'created_at' => $createdAt,
        ];
    }
}
