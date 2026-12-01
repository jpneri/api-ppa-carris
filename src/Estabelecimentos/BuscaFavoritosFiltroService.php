<?php

declare(strict_types=1);

namespace PpaCarris\Api\Estabelecimentos;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Busca estabelecimentos que o utilizador favoritou, com os mesmos filtros de busca_mapa_filtro.
 * Base na tabela favoritos (usuario_id, estabelecimento_id). Sem limite de resultados.
 */
class BuscaFavoritosFiltroService
{
    private Connection $db;
    private BuscaMapaFiltroService $buscaMapaFiltroService;

    public function __construct(?BuscaMapaFiltroService $buscaMapaFiltroService = null)
    {
        $this->db = Database::getConnection();
        $this->buscaMapaFiltroService = $buscaMapaFiltroService ?? new BuscaMapaFiltroService();
    }

    /**
     * Devolve os estabelecimentos favoritos do utilizador que cumprem os filtros.
     * Mesma lógica que busca_mapa_filtro (aberto agora, reserva, benefícios, comodidades, categoria, região).
     * Sem limite: devolve todos os favoritos que cumprirem os filtros.
     *
     * @param int $usuarioId ID do utilizador (JWT)
     * @param array{latitude?: float, longitude?: float, filtros?: array} $params igual a busca_mapa_filtro
     * @return list<array{id: int, nome: string, morada: string|null, municipio_id: int|null, categoria_id: int|null, latitude: string|null, longitude: string|null, telefone: string|null, email: string|null, qnt_avaliacoes: int, nota: int, foto_principal: string|null, distancia_km: float, aberto_agora: bool}>
     */
    public function buscar(int $usuarioId, array $params): array
    {
        $ids = $this->getEstabelecimentoIdsFavoritos($usuarioId);
        $params['estabelecimento_ids'] = $ids;
        return $this->buscaMapaFiltroService->buscar($params);
    }

    /** @return list<int> */
    private function getEstabelecimentoIdsFavoritos(int $usuarioId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT estabelecimento_id FROM favoritos WHERE usuario_id = ? ORDER BY created_at DESC',
            [$usuarioId],
            [\PDO::PARAM_INT]
        );
        $ids = [];
        foreach ($rows as $row) {
            $id = (int) $row['estabelecimento_id'];
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }
}
