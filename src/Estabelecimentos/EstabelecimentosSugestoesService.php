<?php

declare(strict_types=1);

namespace PpaCarris\Api\Estabelecimentos;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;
use PpaCarris\Api\Onboarding\UserPreferencesRepository;

/**
 * Serviço que devolve 18 estabelecimentos: primeiro dos municípios preferidos, depois completa com
 * aleatórios de qualquer município até 18. Agrupados em 3 grupos de 6.
 */
class EstabelecimentosSugestoesService
{
    private const TOTAL = 18;
    private const GRUPO_SIZE = 6;

    private Connection $db;
    private UserPreferencesRepository $preferences;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->preferences = new UserPreferencesRepository();
    }

    /**
     * Retorna até 18 estabelecimentos aleatórios dos municípios (frequentes + interesse) do utilizador.
     * Resposta: 3 grupos de 6, cada item com id, titulo, endereco, foto, municipio_id.
     *
     * @return array{grupos: list<list<array{id: int, titulo: string, endereco: string|null, foto: string|null, municipio_id: int|null}>>, message?: string}
     */
    public function getSugestoes(int $userId): array
    {
        $municipiosIds = $this->getMunicipioIdsFromPreferences($userId);
        if ($municipiosIds === []) {
            return [
                'grupos' => [[], [], []],
                'message' => 'Configure municípios frequentes e/ou de interesse nas preferências para ver sugestões.',
            ];
        }

        $estabelecimentos = $this->buscarEstabelecimentosAleatorios($municipiosIds);

        $itens = array_map(function (array $row) {
            return [
                'id' => (int) $row['id'],
                'titulo' => (string) $row['nome'],
                'endereco' => $row['morada'] ?? null,
                'foto' => $row['foto'] ?? null,
                'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
            ];
        }, $estabelecimentos);

        $grupos = array_chunk($itens, self::GRUPO_SIZE);

        return [
            'grupos' => array_values(array_pad($grupos, 3, [])),
        ];
    }

    /**
     * Obtém IDs de municípios (frequentes + interesse) sem duplicados.
     *
     * @return list<int>
     */
    private function getMunicipioIdsFromPreferences(int $userId): array
    {
        $this->preferences->ensureUserPreferences($userId);
        $row = $this->preferences->getPreferences($userId);
        if ($row === null) {
            return [];
        }

        $ids = [];
        if (!empty($row['municipios_frequentes'])) {
            $decoded = json_decode($row['municipios_frequentes'], true);
            if (is_array($decoded)) {
                $ids = array_merge($ids, array_map('intval', $decoded));
            }
        }
        if (!empty($row['municipios_interesse'])) {
            $decoded = json_decode($row['municipios_interesse'], true);
            if (is_array($decoded)) {
                $ids = array_merge($ids, array_map('intval', $decoded));
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Busca 18 estabelecimentos: primeiro dos municípios preferidos, depois completa com outros até 18.
     * Foto principal da tabela fotos_estabelecimento (igual a mais-proximos).
     *
     * @param list<int> $municipiosIds
     * @return list<array{id: int, nome: string, morada: string|null, foto: string|null, municipio_id: int|null}>
     */
    private function buscarEstabelecimentosAleatorios(array $municipiosIds): array
    {
        $resultado = [];
        $idsUsados = [];

        if ($municipiosIds !== []) {
            $placeholders = implode(',', array_fill(0, count($municipiosIds), '?'));
            $params = array_merge($municipiosIds, [self::TOTAL]);
            $types = array_fill(0, count($params), \PDO::PARAM_INT);

            $sql = "SELECT e.id, e.nome, e.morada, e.municipio_id,
                    (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto
                    FROM estabelecimentos e
                    WHERE e.municipio_id IN ($placeholders)
                    ORDER BY RAND()
                    LIMIT ?";

            $rows = $this->db->fetchAllAssociative($sql, $params, $types);
            foreach ($rows as $row) {
                $idsUsados[] = (int) $row['id'];
                $resultado[] = [
                    'id' => (int) $row['id'],
                    'nome' => (string) $row['nome'],
                    'morada' => isset($row['morada']) ? (string) $row['morada'] : null,
                    'foto' => isset($row['foto']) && $row['foto'] !== '' ? (string) $row['foto'] : null,
                    'municipio_id' => $row['municipio_id'] ?? null,
                ];
            }
        }

        $faltam = self::TOTAL - count($resultado);
        if ($faltam > 0 && $municipiosIds !== [] && $idsUsados !== []) {
            $placeholdersExcluir = implode(',', array_fill(0, count($idsUsados), '?'));
            $placeholdersMunicipios = implode(',', array_fill(0, count($municipiosIds), '?'));
            $sqlRefill = "SELECT e.id, e.nome, e.morada, e.municipio_id,
                    (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto
                    FROM estabelecimentos e
                    WHERE e.id NOT IN ($placeholdersExcluir) AND e.municipio_id IN ($placeholdersMunicipios)
                    ORDER BY RAND()
                    LIMIT ?";
            $params = array_merge($idsUsados, $municipiosIds, [$faltam]);
            $types = array_fill(0, count($params), \PDO::PARAM_INT);
            $rows = $this->db->fetchAllAssociative($sqlRefill, $params, $types);
            foreach ($rows as $row) {
                $idsUsados[] = (int) $row['id'];
                $resultado[] = [
                    'id' => (int) $row['id'],
                    'nome' => (string) $row['nome'],
                    'morada' => isset($row['morada']) ? (string) $row['morada'] : null,
                    'foto' => isset($row['foto']) && $row['foto'] !== '' ? (string) $row['foto'] : null,
                    'municipio_id' => $row['municipio_id'] ?? null,
                ];
            }
        }

        $faltam = self::TOTAL - count($resultado);
        if ($faltam > 0) {
            if ($idsUsados !== []) {
                $placeholdersExcluir = implode(',', array_fill(0, count($idsUsados), '?'));
                $sqlAleatorio = "SELECT e.id, e.nome, e.morada, e.municipio_id,
                        (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto
                        FROM estabelecimentos e
                        WHERE e.id NOT IN ($placeholdersExcluir)
                        ORDER BY RAND()
                        LIMIT ?";
                $params = array_merge($idsUsados, [$faltam]);
            } else {
                $sqlAleatorio = "SELECT e.id, e.nome, e.morada, e.municipio_id,
                        (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto
                        FROM estabelecimentos e
                        ORDER BY RAND()
                        LIMIT ?";
                $params = [$faltam];
            }
            $types = array_fill(0, count($params), \PDO::PARAM_INT);
            $rows = $this->db->fetchAllAssociative($sqlAleatorio, $params, $types);
            foreach ($rows as $row) {
                $resultado[] = [
                    'id' => (int) $row['id'],
                    'nome' => (string) $row['nome'],
                    'morada' => isset($row['morada']) ? (string) $row['morada'] : null,
                    'foto' => isset($row['foto']) && $row['foto'] !== '' ? (string) $row['foto'] : null,
                    'municipio_id' => $row['municipio_id'] ?? null,
                ];
            }
        }

        return $resultado;
    }
}
