<?php

declare(strict_types=1);

namespace PpaCarris\Api\Onboarding;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Retorna estabelecimentos mais próximos de um ponto (Haversine).
 */
class EstabelecimentosProximosService
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Retorna os N estabelecimentos mais próximos de um ponto (latitude, longitude).
     *
     * @param float      $latitude  Latitude do ponto de referência (-90 a 90)
     * @param float      $longitude Longitude do ponto de referência (-180 a 180)
     * @param int        $limit     Número máximo de estabelecimentos (default 5)
     * @param float|null $raioKm    Se definido, só devolve estabelecimentos dentro deste raio em km (ex.: 10)
     * @return list<array{id: int, nome: string, morada: string|null, municipio_id: int|null, categoria_id: int|null, latitude: string|null, longitude: string|null, telefone: string|null, email: string|null, qnt_avaliacoes: int, nota: int, foto_principal: string|null, distancia_km: float}>
     */
    public function getMaisProximos(float $latitude, float $longitude, int $limit = 5, ?float $raioKm = null): array
    {
        $limit = max(1, min(50, (int) $limit));
        $params = [$latitude, $latitude, $longitude];
        $having = '';
        if ($raioKm !== null && $raioKm > 0) {
            $having = ' HAVING distancia_km <= ?';
            $params[] = (float) $raioKm;
        }
        $sql = <<<'SQL'
            SELECT
                e.id,
                e.id_usuario,
                e.nome,
                e.morada,
                e.municipio_id,
                e.categoria_id,
                e.latitude,
                e.longitude,
                e.telefone,
                e.email,
                e.qnt_avaliacoes,
                e.nota,
                (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto_principal,
                (2 * 6371 * ASIN(SQRT(
                    POW(SIN(RADIANS(e.latitude - ?) / 2), 2)
                    + COS(RADIANS(?)) * COS(RADIANS(e.latitude))
                    * POW(SIN(RADIANS(e.longitude - ?) / 2), 2)
                ))) AS distancia_km
            FROM estabelecimentos e
            WHERE e.latitude IS NOT NULL AND e.longitude IS NOT NULL
            %s
            ORDER BY distancia_km ASC
            LIMIT %d
        SQL;
        $sql = sprintf($sql, $having, $limit);

        $rows = $this->db->fetchAllAssociative($sql, $params);

        return array_map(function (array $row) {
            return [
                'id' => (int) $row['id'],
                'id_usuario' => $row['id_usuario'] !== null ? (int) $row['id_usuario'] : null,
                'nome' => $row['nome'],
                'morada' => $row['morada'],
                'municipio_id' => $row['municipio_id'] !== null ? (int) $row['municipio_id'] : null,
                'categoria_id' => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'telefone' => $row['telefone'],
                'email' => $row['email'],
                'qnt_avaliacoes' => (int) ($row['qnt_avaliacoes'] ?? 0),
                'nota' => (int) ($row['nota'] ?? 0),
                'foto_principal' => $row['foto_principal'],
                'distancia_km' => round((float) $row['distancia_km'], 2),
            ];
        }, $rows);
    }
}
