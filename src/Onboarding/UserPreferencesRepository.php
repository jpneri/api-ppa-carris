<?php

declare(strict_types=1);

namespace PpaCarris\Api\Onboarding;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Valida e persiste preferências de onboarding (municípios frequentes/interesse, frequência de uso).
 * Suporta upsert parcial por etapa (PATCH): atualiza apenas os campos enviados e define onboarding_step.
 */
class UserPreferencesRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Garante que existe um registo em user_preferences para o utilizador (nulls e onboarding_step = 0).
     * Não altera dados se o registo já existir.
     */
    public function ensureUserPreferences(int $userId): void
    {
        $this->db->executeStatement(
            'INSERT INTO user_preferences (user_id, onboarding_step)
             VALUES (:user_id, 0)
             ON DUPLICATE KEY UPDATE user_id = user_id',
            ['user_id' => $userId]
        );
    }

    /**
     * Retorna o registo atual de user_preferences ou null se não existir.
     *
     * @return array<string, mixed>|null
     */
    public function getPreferences(int $userId): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT user_id, municipios_frequentes, municipios_interesse, frequencia_uso, onboarding_step, onboarding_status, created_at, updated_at
             FROM user_preferences WHERE user_id = ?',
            [$userId]
        );

        return $row !== false ? $row : null;
    }

    /**
     * Valida que todos os IDs existem na tabela municipios.
     *
     * @param array<int> $ids
     * @throws \Exception se algum ID não existir
     */
    public function validateMunicipioIds(array $ids, string $label = 'municípios'): void
    {
        if ($ids === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAllAssociative(
            'SELECT id FROM municipios WHERE id IN (' . $placeholders . ')',
            array_values($ids)
        );
        $validSet = array_map(fn (array $r) => (int) $r['id'], $rows);
        $invalid = array_diff($ids, $validSet);
        if ($invalid !== []) {
            throw new \Exception(
                'IDs de ' . $label . ' inválidos (não existem na base de dados): ' . implode(', ', $invalid),
                400
            );
        }
    }

    /**
     * Valida que a frequência de uso é uma das permitidas.
     *
     * @param list<string> $allowedIds
     * @throws \Exception se inválido
     */
    public function validateUsageFrequency(string $usageFrequency, array $allowedIds): void
    {
        if (!in_array($usageFrequency, $allowedIds, true)) {
            throw new \Exception(
                'frequencia_uso inválida. Valores permitidos: ' . implode(', ', $allowedIds),
                400
            );
        }
    }

    /**
     * Atualização parcial (PATCH): atualiza apenas os campos presentes em $partial.
     * Inferência de step: usage_frequency -> 3, interest_ids -> 2, frequent_ids -> 1 (máximo enviado).
     * Ao step 3 define onboarding_status = 'Completado'.
     *
     * @param array{frequent_ids?: list<int>, interest_ids?: list<int>, usage_frequency?: string} $partial
     * @param list<string> $allowedFrequencyIds
     */
    public function upsertPreferencesPartial(int $userId, array $partial, array $allowedFrequencyIds): void
    {
        $this->ensureUserPreferences($userId);

        $frequentIds = isset($partial['frequent_ids']) && is_array($partial['frequent_ids'])
            ? array_values(array_map('intval', $partial['frequent_ids']))
            : null;
        $interestIds = isset($partial['interest_ids']) && is_array($partial['interest_ids'])
            ? array_values(array_map('intval', $partial['interest_ids']))
            : null;
        $usageFrequency = isset($partial['usage_frequency']) ? (string) $partial['usage_frequency'] : null;

        if ($frequentIds !== null) {
            $this->validateMunicipioIds($frequentIds, 'municípios frequentes');
        }
        if ($interestIds !== null) {
            $this->validateMunicipioIds($interestIds, 'municípios de interesse');
        }
        if ($usageFrequency !== null && $usageFrequency !== '') {
            $this->validateUsageFrequency($usageFrequency, $allowedFrequencyIds);
        }

        $step = 0;
        if ($usageFrequency !== null && $usageFrequency !== '') {
            $step = 3;
        } elseif ($interestIds !== null) {
            $step = 2;
        } elseif ($frequentIds !== null) {
            $step = 1;
        }

        $sets = [];
        $params = ['user_id' => $userId];

        if ($frequentIds !== null) {
            $sets[] = 'municipios_frequentes = :municipios_frequentes';
            $params['municipios_frequentes'] = json_encode($frequentIds);
        }
        if ($interestIds !== null) {
            $sets[] = 'municipios_interesse = :municipios_interesse';
            $params['municipios_interesse'] = json_encode($interestIds);
        }
        if ($usageFrequency !== null) {
            $sets[] = 'frequencia_uso = :frequencia_uso';
            $params['frequencia_uso'] = $usageFrequency;
        }

        if ($sets === []) {
            return;
        }

        $sets[] = 'onboarding_step = :onboarding_step';
        $params['onboarding_step'] = $step;

        if ($step === 3) {
            $sets[] = "onboarding_status = 'Completado'";
        }

        $sql = 'UPDATE user_preferences SET ' . implode(', ', $sets) . ' WHERE user_id = :user_id';
        $this->db->executeStatement($sql, $params);
    }

    /**
     * Grava ou atualiza as preferências de onboarding do utilizador (todos os campos de uma vez).
     * Mantido para compatibilidade; preferir upsertPreferencesPartial para atualização por etapa.
     *
     * @param array<int> $frequentIds IDs dos municípios frequentes
     * @param array<int> $interestIds IDs dos municípios de interesse
     */
    public function savePreferences(
        int $userId,
        array $frequentIds,
        array $interestIds,
        string $usageFrequency
    ): void {
        $this->validateMunicipioIds($frequentIds, 'municípios frequentes');
        $this->validateMunicipioIds($interestIds, 'municípios de interesse');

        $frequentJson = json_encode(array_values($frequentIds));
        $interestJson = json_encode(array_values($interestIds));

        $this->db->executeStatement(
            'INSERT INTO user_preferences (user_id, municipios_frequentes, municipios_interesse, frequencia_uso, onboarding_step, onboarding_status)
             VALUES (:user_id, :municipios_frequentes, :municipios_interesse, :frequencia_uso, 3, \'Completado\')
             ON DUPLICATE KEY UPDATE
                municipios_frequentes = VALUES(municipios_frequentes),
                municipios_interesse = VALUES(municipios_interesse),
                frequencia_uso = VALUES(frequencia_uso),
                onboarding_step = 3,
                onboarding_status = \'Completado\'',
            [
                'user_id' => $userId,
                'municipios_frequentes' => $frequentJson,
                'municipios_interesse' => $interestJson,
                'frequencia_uso' => $usageFrequency,
            ]
        );
    }

    /**
     * Atualiza apenas onboarding_step e opcionalmente onboarding_status em user_preferences.
     * Não altera municipios_frequentes, municipios_interesse nem frequencia_uso.
     *
     * @param int $userId
     * @param int $onboardingStep 0, 1, 2 ou 3
     * @param string|null $onboardingStatus 'Pulado' ou 'Completado', ou null para não alterar
     */
    public function updateOnboardingStatus(int $userId, int $onboardingStep, ?string $onboardingStatus = null): void
    {
        $this->ensureUserPreferences($userId);

        $allowedStatus = ['Pulado', 'Completado'];
        if ($onboardingStatus !== null && !in_array($onboardingStatus, $allowedStatus, true)) {
            throw new \Exception(
                'onboarding_status inválido. Valores permitidos: ' . implode(', ', $allowedStatus),
                400
            );
        }

        if ($onboardingStep < 0 || $onboardingStep > 3) {
            throw new \Exception('onboarding_step deve ser 0, 1, 2 ou 3.', 400);
        }

        $sets = ['onboarding_step = :onboarding_step'];
        $params = ['user_id' => $userId, 'onboarding_step' => $onboardingStep];

        if ($onboardingStatus !== null) {
            $sets[] = 'onboarding_status = :onboarding_status';
            $params['onboarding_status'] = $onboardingStatus;
        }

        $sql = 'UPDATE user_preferences SET ' . implode(', ', $sets) . ' WHERE user_id = :user_id';
        $this->db->executeStatement($sql, $params);
    }

    /**
     * Retorna os IDs de municípios (frequentes + interesse) das preferências do utilizador.
     *
     * @return list<int>
     */
    public function getMunicipioIdsByUserId(int $userId): array
    {
        $prefs = $this->db->fetchAssociative(
            'SELECT municipios_frequentes, municipios_interesse FROM user_preferences WHERE user_id = ?',
            [$userId]
        );

        if (!$prefs) {
            throw new \Exception('Preferências do utilizador não encontradas. Complete o onboarding de preferências primeiro.', 400);
        }

        $municipiosIds = [];
        if (!empty($prefs['municipios_frequentes'])) {
            $frequentes = json_decode($prefs['municipios_frequentes'], true) ?? [];
            $municipiosIds = array_merge($municipiosIds, $frequentes);
        }
        if (!empty($prefs['municipios_interesse'])) {
            $interesse = json_decode($prefs['municipios_interesse'], true) ?? [];
            $municipiosIds = array_merge($municipiosIds, $interesse);
        }

        return array_values(array_unique(array_map('intval', $municipiosIds)));
    }
}
