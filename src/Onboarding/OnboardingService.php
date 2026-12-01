<?php

declare(strict_types=1);

namespace PpaCarris\Api\Onboarding;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Orquestrador do onboarding: delega em OnboardingOptions, UserPreferencesRepository,
 * IndicationService e EstabelecimentosProximosService. Mantém a API pública para os controllers.
 */
class OnboardingService
{
    private Connection $db;
    private OnboardingOptions $options;
    private UserPreferencesRepository $preferences;
    private IndicationService $indicationService;
    private EstabelecimentosProximosService $proximosService;

    public function __construct(
        ?OnboardingOptions $options = null,
        ?UserPreferencesRepository $preferences = null,
        ?IndicationService $indicationService = null,
        ?EstabelecimentosProximosService $proximosService = null
    ) {
        $this->db = Database::getConnection();
        $this->options = $options ?? new OnboardingOptions();
        $this->preferences = $preferences ?? new UserPreferencesRepository();
        $this->indicationService = $indicationService ?? new IndicationService();
        $this->proximosService = $proximosService ?? new EstabelecimentosProximosService();
    }

    /** @return list<array{id: int, nome: string}> */
    public function getMunicipios(): array
    {
        return $this->options->getMunicipios();
    }

    /** @return list<array{id: string, label: string}> */
    public function getFrequencias(): array
    {
        return $this->options->getFrequencias();
    }

    public function getSetupOptions(): array
    {
        return $this->options->getSetupOptions();
    }

    /**
     * Garante que existe um registo em user_preferences para o utilizador (nulls, onboarding_step = 0).
     */
    public function ensureUserPreferences(int $userId): void
    {
        $this->preferences->ensureUserPreferences($userId);
    }

    /**
     * Retorna o estado atual das preferências do utilizador (para resposta da API).
     *
     * @return array{municipios_frequentes: array|null, municipios_interesse: array|null, frequencia_uso: string|null, onboarding_step: int, onboarding_completed_at: string|null} onboarding_completed_at é null, 'Pulado' ou 'Completado'
     */
    public function getPreferences(int $userId): array
    {
        $row = $this->preferences->getPreferences($userId);
        if ($row === null) {
            return [
                'municipios_frequentes' => null,
                'municipios_interesse' => null,
                'frequencia_uso' => null,
                'onboarding_step' => 0,
                'onboarding_completed_at' => null,
            ];
        }
        $frequentes = $row['municipios_frequentes'] ?? null;
        $interesse = $row['municipios_interesse'] ?? null;
        $status = $row['onboarding_status'] ?? null;
        return [
            'municipios_frequentes' => $frequentes !== null && $frequentes !== '' ? (json_decode($frequentes, true) ?? []) : null,
            'municipios_interesse' => $interesse !== null && $interesse !== '' ? (json_decode($interesse, true) ?? []) : null,
            'frequencia_uso' => $row['frequencia_uso'] !== null ? (string) $row['frequencia_uso'] : null,
            'onboarding_step' => (int) ($row['onboarding_step'] ?? 0),
            'onboarding_completed_at' => $status !== null && $status !== '' ? (string) $status : null,
        ];
    }

    /**
     * Atualização parcial (PATCH): aceita qualquer subconjunto de frequent_ids, interest_ids, usage_frequency.
     * Atualiza apenas os campos enviados e define onboarding_step (1, 2 ou 3). Retorna o estado atualizado.
     *
     * @param array{frequent_ids?: list<int>, interest_ids?: list<int>, usage_frequency?: string} $data
     * @return array{municipios_frequentes: array|null, municipios_interesse: array|null, frequencia_uso: string|null, onboarding_step: int, onboarding_completed_at: string|null} onboarding_completed_at é null, 'Pulado' ou 'Completado'
     */
    public function updatePreferencesPartial(int $userId, array $data): array
    {
        $allowedIds = array_column($this->options->getFrequencias(), 'id');
        $this->preferences->upsertPreferencesPartial($userId, $data, $allowedIds);
        return $this->getPreferences($userId);
    }

    public function savePreferences(
        int $userId,
        array $frequentIds,
        array $interestIds,
        string $usageFrequency
    ): void {
        $this->preferences->savePreferences($userId, $frequentIds, $interestIds, $usageFrequency);
    }

    /**
     * Busca estabelecimentos por categoria e termo, filtrados pelos municípios das preferências do utilizador.
     * Foto principal obtida da tabela fotos_estabelecimento (tipo_foto = 'principal'), exposta como foto_url na API.
     * rating_referencia não existe na BD, devolve null.
     *
     * @return array<array{id: int, nome: string, morada: string|null, rating_referencia: float|null, categoria_id: int|null, municipio_id: int|null, qnt_avaliacoes: int, nota: int, foto_url: string|null}>
     */
    public function searchPlaces(int $userId, int $categoriaId, string $moradaQuery = ''): array
    {
        $this->preferences->ensureUserPreferences($userId);
        $municipiosIds = $this->preferences->getMunicipioIdsByUserId($userId);

        $sql = "SELECT l.id, l.nome, l.morada, l.categoria_id, l.municipio_id, l.qnt_avaliacoes, l.nota,
                (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = l.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto_url
                FROM estabelecimentos l
                WHERE l.categoria_id = ?";
        $params = [$categoriaId];

        // Só aplica filtro de municípios quando não há termo de busca (listagem por preferências)
        if ($moradaQuery === '' && $municipiosIds !== []) {
            $municipiosPlaceholders = implode(',', array_fill(0, count($municipiosIds), '?'));
            $sql .= " AND l.municipio_id IN ($municipiosPlaceholders)";
            $params = array_merge($params, $municipiosIds);
        }

        if ($moradaQuery !== '') {
            $sql .= " AND (l.nome LIKE ? OR l.morada LIKE ?)";
            $searchTerm = $moradaQuery . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql .= " ORDER BY l.nome ASC LIMIT 50";

        $rows = $this->db->fetchAllAssociative($sql, $params);

        return array_map(function (array $row) {
            return [
                'id' => (int) $row['id'],
                'nome' => $row['nome'],
                'morada' => $row['morada'],
                'rating_referencia' => null,
                'categoria_id' => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
                'qnt_avaliacoes' => (int) ($row['qnt_avaliacoes'] ?? 0),
                'nota' => (int) ($row['nota'] ?? 0),
                'foto_url' => isset($row['foto_url']) ? $row['foto_url'] : null,
            ];
        }, $rows);
    }

    /** @return array{next_step: int|null, completed: bool} */
    public function confirmIndication(int $userId, int $localId, int $ordem): array
    {
        return $this->indicationService->confirmIndication($userId, $localId, $ordem);
    }

    /**
     * Retorna user_preferences e user_indications do utilizador (para endpoint com token).
     *
     * @return array{user_preferences: array, user_indications: list<array{id: int, user_id: int, local_id: int, ordem_fluxo: int, status: string|null, created_at: string}>}
     */
    public function getUserOnboardingData(int $userId): array
    {
        $this->preferences->ensureUserPreferences($userId);
        return [
            'user_preferences' => $this->getPreferences($userId),
            'user_indications' => $this->indicationService->getIndicationsByUserId($userId),
        ];
    }

    /**
     * Retorna os N estabelecimentos mais próximos de um ponto (latitude, longitude).
     *
     * @param float|null $raioKm Se definido, só devolve estabelecimentos dentro deste raio em km (ex.: 10)
     * @return list<array{id: int, nome: string, morada: string|null, municipio_id: int|null, categoria_id: int|null, latitude: string|null, longitude: string|null, telefone: string|null, email: string|null, qnt_avaliacoes: int, nota: int, foto_principal: string|null, distancia_km: float}>
     */
    public function getEstabelecimentosMaisProximos(float $latitude, float $longitude, int $limit = 5, ?float $raioKm = null): array
    {
        return $this->proximosService->getMaisProximos($latitude, $longitude, $limit, $raioKm);
    }

    /**
     * Atualiza o estado de onboarding em user_preferences e/ou o status em user_indications.
     * user_preferences: onboarding_step obrigatório; onboarding_status, municipios_frequentes,
     * municipios_interesse e frequencia_uso opcionais (quando enviados, são persistidos).
     * user_indications: lista de { ordem_fluxo: 1|2|3, status: 'Incompleto'|'Completado' } (Incompleto = entrou no passo; Completado = confirmou local).
     *
     * @param int $userId
     * @param array|null $userPreferences { onboarding_step: int, onboarding_status?: 'Pulado'|'Completado', municipios_frequentes?: list<int>, municipios_interesse?: list<int>, frequencia_uso?: string } ou null
     * @param array|null $userIndications lista de { ordem_fluxo: int, status: string } ou null
     * @return array{user_preferences?: array, user_indications?: list<array>}
     */
    public function updateStatus(int $userId, ?array $userPreferences = null, ?array $userIndications = null): array
    {
        $result = [];

        if ($userPreferences !== null) {
            $step = isset($userPreferences['onboarding_step']) ? (int) $userPreferences['onboarding_step'] : null;
            if ($step === null) {
                throw new \Exception('user_preferences requer onboarding_step.', 400);
            }
            $status = isset($userPreferences['onboarding_status']) ? (string) $userPreferences['onboarding_status'] : null;

            // Persistir preferências parciais se enviadas (municipios_frequentes, municipios_interesse, frequencia_uso)
            $partial = [];
            if (array_key_exists('municipios_frequentes', $userPreferences)) {
                $v = $userPreferences['municipios_frequentes'];
                $partial['frequent_ids'] = is_array($v) ? array_map('intval', $v) : [];
            }
            if (array_key_exists('municipios_interesse', $userPreferences)) {
                $v = $userPreferences['municipios_interesse'];
                $partial['interest_ids'] = is_array($v) ? array_map('intval', $v) : [];
            }
            if (array_key_exists('frequencia_uso', $userPreferences)) {
                $partial['usage_frequency'] = (string) $userPreferences['frequencia_uso'];
            }
            if ($partial !== []) {
                $allowedIds = array_column($this->options->getFrequencias(), 'id');
                $this->preferences->upsertPreferencesPartial($userId, $partial, $allowedIds);
            }

            $this->preferences->updateOnboardingStatus($userId, $step, $status !== '' ? $status : null);
            $result['user_preferences'] = $this->getPreferences($userId);
        }

        if ($userIndications !== null) {
            $items = array_key_exists(0, $userIndications) ? $userIndications : [$userIndications];
            foreach ($items as $item) {
                $ordemFluxo = isset($item['ordem_fluxo']) ? (int) $item['ordem_fluxo'] : 0;
                $status = isset($item['status']) ? (string) $item['status'] : '';
                if ($ordemFluxo >= 1 && $ordemFluxo <= 3 && $status !== '') {
                    $this->indicationService->updateIndicationStatus($userId, $ordemFluxo, $status);
                }
            }
            $result['user_indications'] = $this->indicationService->getIndicationsByUserId($userId);
        }

        if ($result === []) {
            throw new \Exception('Envie user_preferences e/ou user_indications.', 400);
        }

        return $result;
    }
}
