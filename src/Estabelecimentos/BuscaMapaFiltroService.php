<?php

declare(strict_types=1);

namespace PpaCarris\Api\Estabelecimentos;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Serviço de busca de estabelecimentos para mapa com filtros combinados:
 * aberto agora, aceita reserva, com benefícios, comodidades (pet, vegano, etc.), categoria e região/distância.
 * Horário "aberto agora" usa fuso Europe/Lisbon. "Perto de mim" aplica-se quando o filtro é pedido ou quando
 * só é passada a localização (sem filtros) — nesse caso devolve os 5 estabelecimentos mais próximos.
 */
class BuscaMapaFiltroService
{
    private Connection $db;

    /** Slug/nome normalizado -> municipio_id (apenas estabelecimentos) */
    private const MUNICIPIOS_MAPA = [
        'alcochete' => 16,
        'almada' => 8,
        'amadora' => 2,
        'barreiro' => 10,
        'cascais' => 7,
        'lisboa' => 1,
        'loures' => 6,
        'mafra' => 23,
        'moita' => 11,
        'montijo' => 12,
        'odivelas' => 5,
        'oeiras' => 4,
        'palmela' => 14,
        'seixal' => 9,
        'sesimbra' => 15,
        'setúbal' => 13,
        'setubal' => 13,
        'sintra' => 3,
        'vila franca de xira' => 24,
    ];

    /** Slug/nome normalizado -> categoria_id (categorias tipo estabelecimento 1-12) */
    private const CATEGORIAS_MAPA = [
        'todas' => null,
        'portuguesa' => 4,
        'italiana' => 2,
        'brasileira' => 1,
        'japonesa' => 3,
        'chinesa' => 8,
        'fast food' => 7,
        'indiana' => 5,
        'vegetariana' => 9,
        'pequeno-almoço' => 6,
        'pequeno almoco' => 6,
        'mexicana' => 10,
        'doces' => 11,
        'pastelaria' => 12,
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Busca estabelecimentos com filtros opcionais.
     *
     * @param array{latitude?: float, longitude?: float, filtros?: array, tipo_mapa?: string, termo?: string} $params
     *   - latitude, longitude: opcionais; obrigatórios apenas se filtro "perto de mim" for usado
     *   - tipo_mapa: "normal" (default) ou "underground"; underground = só estabelecimentos com menos de 5 avaliações
     *   - filtros: array com chaves opcionais:
     *     - aberto_agora (bool)
     *     - aceita_reserva (bool)
     *     - com_beneficios (bool)
     *     - pet_friendly (bool)
     *     - opcoes_veganas (bool)
     *     - opcoes_vegetarianas (bool)
     *     - opcoes_sem_glutem (bool)
     *     - opcoes_sem_lactose (bool)
     *     - categoria (string): todas|portuguesa|italiana|...
     *     - regiao (array): ex. ["perto de mim"] ou ["lisboa","cascais"] ou ambos
     *     - estabelecimento_ids (array, interno): quando definido, restringe a estes IDs (ex.: favoritos) e não aplica limite 5
     *     - termo (string): quando preenchido, ignora filtros e busca por nome (LIKE %termo%); usa apenas latitude, longitude e tipo_mapa; ordena por distância ou nome
     * @param array|null $debugOut Se não null, será preenchido com ['sql' => string, 'params' => array] (para debug quando resultados vazios)
     * @return list<array{id: int, nome: string, morada: string|null, municipio_id: int|null, categoria_id: int|null, latitude: string|null, longitude: string|null, telefone: string|null, email: string|null, qnt_avaliacoes: int, nota: int, foto_principal: string|null, distancia_km: float, aberto_agora: bool}> qnt_avaliacoes=COUNT em avaliacoes; nota=média de todos os votos (soma de nota_variedade+nota_limpeza+nota_preco+nota_localizacao / número total de votos)
     */
    public function buscar(array $params, ?array &$debugOut = null): array
    {
        $latitude = isset($params['latitude']) && is_numeric($params['latitude']) ? (float) $params['latitude'] : null;
        $longitude = isset($params['longitude']) && is_numeric($params['longitude']) ? (float) $params['longitude'] : null;
        $filtros = $params['filtros'] ?? [];
        $tipoMapa = isset($params['tipo_mapa']) ? mb_strtolower(trim((string) $params['tipo_mapa']), 'UTF-8') : 'normal';
        if ($tipoMapa !== 'underground') {
            $tipoMapa = 'normal';
        }
        $termo = isset($params['termo']) ? trim((string) $params['termo']) : '';
        $raioKm = null;
        if (!empty($params['restringir'])) {
            $raioKm = isset($params['raio_km']) && is_numeric($params['raio_km']) ? (float) $params['raio_km'] : 10.0;
            if ($raioKm <= 0) {
                $raioKm = 10.0;
            }
            if ($raioKm > 500) {
                $raioKm = 500.0;
            }
        }

        /** @var list<int>|null */
        $estabelecimentoIds = isset($params['estabelecimento_ids']) && is_array($params['estabelecimento_ids'])
            ? array_values(array_filter(array_map('intval', $params['estabelecimento_ids']), fn ($id) => $id > 0))
            : null;
        if ($estabelecimentoIds !== null && $estabelecimentoIds === []) {
            return [];
        }

        // Busca por termo: ignora filtros; usa apenas latitude, longitude, termo e tipo_mapa; LIKE no nome; ordena por distância ou nome
        if ($termo !== '') {
            return $this->buscarPorTermo($termo, $latitude, $longitude, $tipoMapa, $raioKm, $debugOut);
        }

        $pertoDeMim = $this->temFiltroRegiaoPertoDeMim($filtros);
        $idsMunicipios = $this->idsMunicipiosFromRegiao($filtros);
        $categoriaId = $this->categoriaIdFromFiltro($filtros);

        // Por defeito: só localização e nenhum filtro → mais perto de mim, limitado a 5 (não aplicar se estabelecimento_ids = favoritos)
        $limit = null;
        if ($estabelecimentoIds === null && $latitude !== null && $longitude !== null && !$this->temAlgumFiltroAtivo($filtros)) {
            $pertoDeMim = true;
            $limit = 5;
        }

        $conditions = ['1=1'];
        $queryParams = [];
        $queryTypes = [];

        // Restringir a estabelecimentos (ex.: IDs dos favoritos do utilizador)
        if ($estabelecimentoIds !== null && $estabelecimentoIds !== []) {
            $placeholders = implode(',', array_fill(0, count($estabelecimentoIds), '?'));
            $conditions[] = "e.id IN ($placeholders)";
            foreach ($estabelecimentoIds as $id) {
                $queryParams[] = $id;
                $queryTypes[] = \PDO::PARAM_INT;
            }
        }

        // Categoria (todas = não filtra)
        if ($categoriaId !== null) {
            $conditions[] = 'e.categoria_id = ?';
            $queryParams[] = $categoriaId;
            $queryTypes[] = \PDO::PARAM_INT;
        }

        // Região: municípios específicos só quando "perto de mim" NÃO está selecionado.
        // Se "perto de mim" estiver em regiao, não filtrar por município — listar o que está perto.
        if ($idsMunicipios !== [] && !$pertoDeMim) {
            $placeholders = implode(',', array_fill(0, count($idsMunicipios), '?'));
            $conditions[] = "e.municipio_id IN ($placeholders)";
            foreach ($idsMunicipios as $id) {
                $queryParams[] = $id;
                $queryTypes[] = \PDO::PARAM_INT;
            }
        }

        // Aceita reserva
        if (!empty($filtros['aceita_reserva'])) {
            $conditions[] = "(e.reservas_pela_app IS NOT NULL AND LOWER(e.reservas_pela_app) LIKE '%aceita%')";
        }

        // Com benefícios: existe registo em beneficios com estabelecimento = e.nome
        if (!empty($filtros['com_beneficios'])) {
            $conditions[] = "EXISTS (SELECT 1 FROM beneficios b WHERE b.estabelecimento = e.nome)";
        }

        // Comodidades (texto compatível: vegana, pet, etc.)
        if (!empty($filtros['pet_friendly'])) {
            $conditions[] = "(e.animais_estimacao IS NOT NULL AND (LOWER(e.animais_estimacao) LIKE '%cães%' OR LOWER(e.animais_estimacao) LIKE '%gatos%' OR LOWER(e.animais_estimacao) LIKE '%pet%' OR LOWER(e.animais_estimacao) LIKE '%animal%') AND LOWER(e.animais_estimacao) NOT LIKE '%não permite%')";
        }
        if (!empty($filtros['opcoes_veganas'])) {
            $conditions[] = "(e.opcoes_menu IS NOT NULL AND LOWER(e.opcoes_menu) LIKE '%vegana%')";
        }
        if (!empty($filtros['opcoes_vegetarianas'])) {
            $conditions[] = "(e.opcoes_menu IS NOT NULL AND LOWER(e.opcoes_menu) LIKE '%vegetariana%')";
        }
        if (!empty($filtros['opcoes_sem_glutem'])) {
            $conditions[] = "(e.opcoes_menu IS NOT NULL AND (LOWER(e.opcoes_menu) LIKE '%glúten%' OR LOWER(e.opcoes_menu) LIKE '%glutem%'))";
        }
        if (!empty($filtros['opcoes_sem_lactose'])) {
            $conditions[] = "(e.opcoes_menu IS NOT NULL AND LOWER(e.opcoes_menu) LIKE '%lactose%')";
        }

        // tipo_mapa: underground = só estabelecimentos com menos de 5 avaliações (contagem real em avaliacoes)
        if ($tipoMapa === 'underground') {
            $conditions[] = '(SELECT COUNT(*) FROM avaliacoes a WHERE a.estabelecimento_id = e.id) < 5';
        }

        $whereSql = implode(' AND ', $conditions);

        // "Perto de mim": só aplica se filtro pedido E coordenadas fornecidas; senão não restringe por distância
        $haversineSelect = 'NULL AS distancia_km';
        $orderSql = 'e.nome ASC';
        if ($pertoDeMim && $latitude !== null && $longitude !== null) {
            $haversineSelect = "(2 * 6371 * ASIN(SQRT(
                POW(SIN(RADIANS(e.latitude - ?) / 2), 2)
                + COS(RADIANS(?)) * COS(RADIANS(e.latitude))
                * POW(SIN(RADIANS(e.longitude - ?) / 2), 2)
            ))) AS distancia_km";
            array_push($queryParams, $latitude, $latitude, $longitude);
            $queryTypes[] = \PDO::PARAM_STR;
            $queryTypes[] = \PDO::PARAM_STR;
            $queryTypes[] = \PDO::PARAM_STR;
            $orderSql = 'distancia_km ASC, e.nome ASC';
        }

        $limitSql = '';
        if ($limit !== null) {
            $limitSql = ' LIMIT ?';
            $queryParams[] = $limit;
            $queryTypes[] = \PDO::PARAM_INT;
        }

        $havingSql = '';
        if ($raioKm !== null && $pertoDeMim && $latitude !== null && $longitude !== null) {
            $havingSql = ' HAVING distancia_km <= ?';
            $queryParams[] = $raioKm;
            $queryTypes[] = \PDO::PARAM_STR;
        }

        $sql = "SELECT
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
                (SELECT COUNT(*) FROM avaliacoes a WHERE a.estabelecimento_id = e.id) AS qnt_avaliacoes,
                (SELECT COALESCE(ROUND((SUM(av.nota_variedade) + SUM(av.nota_limpeza) + SUM(av.nota_preco) + SUM(av.nota_localizacao)) / NULLIF(COUNT(av.nota_variedade) + COUNT(av.nota_limpeza) + COUNT(av.nota_preco) + COUNT(av.nota_localizacao), 0), 0), 0) FROM avaliacoes av WHERE av.estabelecimento_id = e.id) AS nota,
                e.horario_segunda,
                e.horario_terca,
                e.horario_quarta,
                e.horario_quinta,
                e.horario_sexta,
                e.horario_sabado,
                e.horario_domingo,
                e.horario_feriados,
                (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto_principal,
                $haversineSelect
            FROM estabelecimentos e
            WHERE e.latitude IS NOT NULL AND e.longitude IS NOT NULL
            AND $whereSql
            $havingSql
            ORDER BY $orderSql$limitSql";

        if ($debugOut !== null) {
            $debugOut = ['sql' => $sql, 'params' => $queryParams];
        }

        $rows = $this->db->fetchAllAssociative($sql, $queryParams, $queryTypes);

        // Fuso Portugal para "aberto agora"
        $tz = new \DateTimeZone('Europe/Lisbon');
        $now = new \DateTimeImmutable('now', $tz);
        $diaSemana = (int) $now->format('N'); // 1=Seg .. 7=Dom
        $minutosAgora = (int) $now->format('G') * 60 + (int) $now->format('i');

        $abertoAgoraFiltro = !empty($filtros['aberto_agora']);
        $result = [];
        foreach ($rows as $row) {
            $abertoAgora = $this->estaAbertoAgora($row, $diaSemana, $minutosAgora);
            if ($abertoAgoraFiltro && !$abertoAgora) {
                continue;
            }
            $distanciaKm = isset($row['distancia_km']) && $row['distancia_km'] !== null
                ? round((float) $row['distancia_km'], 2)
                : 0.0;
            $result[] = [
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
                'distancia_km' => $distanciaKm,
                'aberto_agora' => $abertoAgora,
            ];
        }

        return $result;
    }

    /**
     * Busca por termo no nome: ignora filtros; LIKE %termo%; respeita tipo_mapa (underground); ordena por distância ou nome.
     * Limite de 100 resultados.
     * @param float|null $raioKm Quando definido e há coordenadas, só devolve estabelecimentos dentro deste raio em km
     * @param array|null $debugOut Se não null, será preenchido com ['sql' => string, 'params' => array]
     */
    private function buscarPorTermo(string $termo, ?float $latitude, ?float $longitude, string $tipoMapa, ?float $raioKm = null, ?array &$debugOut = null): array
    {
        $conditions = ['e.latitude IS NOT NULL', 'e.longitude IS NOT NULL', 'e.nome LIKE ?'];
        $queryParams = [];
        $queryTypes = [];

        if ($tipoMapa === 'underground') {
            $conditions[] = '(SELECT COUNT(*) FROM avaliacoes a WHERE a.estabelecimento_id = e.id) < 5';
        }

        $whereSql = implode(' AND ', $conditions);

        $haversineSelect = 'NULL AS distancia_km';
        $orderSql = 'e.nome ASC';
        if ($latitude !== null && $longitude !== null) {
            $haversineSelect = "(2 * 6371 * ASIN(SQRT(
                POW(SIN(RADIANS(e.latitude - ?) / 2), 2)
                + COS(RADIANS(?)) * COS(RADIANS(e.latitude))
                * POW(SIN(RADIANS(e.longitude - ?) / 2), 2)
            ))) AS distancia_km";
            $queryParams[] = $latitude;
            $queryParams[] = $latitude;
            $queryParams[] = $longitude;
            $queryTypes[] = \PDO::PARAM_STR;
            $queryTypes[] = \PDO::PARAM_STR;
            $queryTypes[] = \PDO::PARAM_STR;
            $orderSql = 'distancia_km ASC, e.nome ASC';
        }
        $queryParams[] = '%' . $termo . '%';
        $queryTypes[] = \PDO::PARAM_STR;

        $havingSql = '';
        if ($raioKm !== null && $latitude !== null && $longitude !== null) {
            $havingSql = ' HAVING distancia_km <= ?';
            $queryParams[] = $raioKm;
            $queryTypes[] = \PDO::PARAM_STR;
        }

        $sql = "SELECT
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
                (SELECT COUNT(*) FROM avaliacoes a WHERE a.estabelecimento_id = e.id) AS qnt_avaliacoes,
                (SELECT COALESCE(ROUND((SUM(av.nota_variedade) + SUM(av.nota_limpeza) + SUM(av.nota_preco) + SUM(av.nota_localizacao)) / NULLIF(COUNT(av.nota_variedade) + COUNT(av.nota_limpeza) + COUNT(av.nota_preco) + COUNT(av.nota_localizacao), 0), 0), 0) FROM avaliacoes av WHERE av.estabelecimento_id = e.id) AS nota,
                e.horario_segunda,
                e.horario_terca,
                e.horario_quarta,
                e.horario_quinta,
                e.horario_sexta,
                e.horario_sabado,
                e.horario_domingo,
                e.horario_feriados,
                (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = 'principal' LIMIT 1) AS foto_principal,
                $haversineSelect
            FROM estabelecimentos e
            WHERE $whereSql
            $havingSql
            ORDER BY $orderSql
            LIMIT 100";

        if ($debugOut !== null) {
            $debugOut = ['sql' => $sql, 'params' => $queryParams];
        }

        $rows = $this->db->fetchAllAssociative($sql, $queryParams, $queryTypes);

        $tz = new \DateTimeZone('Europe/Lisbon');
        $now = new \DateTimeImmutable('now', $tz);
        $diaSemana = (int) $now->format('N');
        $minutosAgora = (int) $now->format('G') * 60 + (int) $now->format('i');

        $result = [];
        foreach ($rows as $row) {
            $abertoAgora = $this->estaAbertoAgora($row, $diaSemana, $minutosAgora);
            $distanciaKm = isset($row['distancia_km']) && $row['distancia_km'] !== null
                ? round((float) $row['distancia_km'], 2)
                : 0.0;
            $result[] = [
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
                'distancia_km' => $distanciaKm,
                'aberto_agora' => $abertoAgora,
            ];
        }
        return $result;
    }

    /** Indica se há algum filtro ativo que restrinja resultados (exclui "só localização"). */
    private function temAlgumFiltroAtivo(array $filtros): bool
    {
        if (!empty($filtros['aberto_agora']) || !empty($filtros['aceita_reserva']) || !empty($filtros['com_beneficios'])) {
            return true;
        }
        if (!empty($filtros['pet_friendly']) || !empty($filtros['opcoes_veganas']) || !empty($filtros['opcoes_vegetarianas'])
            || !empty($filtros['opcoes_sem_glutem']) || !empty($filtros['opcoes_sem_lactose'])) {
            return true;
        }
        $categoria = isset($filtros['categoria']) ? trim((string) $filtros['categoria']) : '';
        $normCat = mb_strtolower($categoria, 'UTF-8');
        if ($categoria !== '' && $normCat !== 'todas') {
            return true;
        }
        $regiao = $filtros['regiao'] ?? [];
        if (is_array($regiao)) {
            foreach ($regiao as $r) {
                $v = is_string($r) ? trim($r) : '';
                if ($v !== '') {
                    return true;
                }
            }
        }
        return false;
    }

    private function temFiltroRegiaoPertoDeMim(array $filtros): bool
    {
        $regiao = $filtros['regiao'] ?? [];
        if (!is_array($regiao)) {
            return false;
        }
        foreach ($regiao as $r) {
            $v = is_string($r) ? trim($r) : '';
            if (mb_strtolower($v, 'UTF-8') === 'perto de mim') {
                return true;
            }
        }
        return false;
    }

    /** @return list<int> */
    private function idsMunicipiosFromRegiao(array $filtros): array
    {
        $regiao = $filtros['regiao'] ?? [];
        if (!is_array($regiao)) {
            return [];
        }
        $ids = [];
        foreach ($regiao as $r) {
            $v = is_string($r) ? trim($r) : '';
            $v = mb_strtolower($v, 'UTF-8');
            if ($v === '' || $v === 'perto de mim') {
                continue;
            }
            $norm = preg_replace('/\s+/u', ' ', $v);
            if (isset(self::MUNICIPIOS_MAPA[$norm])) {
                $id = self::MUNICIPIOS_MAPA[$norm];
                if (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }
        return $ids;
    }

    private function categoriaIdFromFiltro(array $filtros): ?int
    {
        $c = $filtros['categoria'] ?? 'todas';
        $norm = mb_strtolower(trim((string) $c), 'UTF-8');
        $norm = preg_replace('/\s+/u', ' ', $norm);
        return self::CATEGORIAS_MAPA[$norm] ?? null;
    }

    /**
     * Verifica se um estabelecimento está aberto agora (fuso Europe/Lisbon).
     * Útil para incluir aberto_agora em respostas de outros endpoints (ex.: favorito).
     */
    public function estaAbertoAgoraParaEstabelecimento(int $estabelecimentoId): bool
    {
        $row = $this->db->fetchAssociative(
            'SELECT id, horario_segunda, horario_terca, horario_quarta, horario_quinta, horario_sexta, horario_sabado, horario_domingo, horario_feriados FROM estabelecimentos WHERE id = ?',
            [$estabelecimentoId],
            [\PDO::PARAM_INT]
        );
        if ($row === false) {
            return false;
        }
        $tz = new \DateTimeZone('Europe/Lisbon');
        $now = new \DateTimeImmutable('now', $tz);
        $diaSemana = (int) $now->format('N');
        $minutosAgora = (int) $now->format('G') * 60 + (int) $now->format('i');
        return $this->estaAbertoAgora($row, $diaSemana, $minutosAgora);
    }

    /**
     * Verifica se o estabelecimento está aberto no dia da semana e minuto atuais (Portugal).
     */
    private function estaAbertoAgora(array $row, int $diaSemana, int $minutosAgora): bool
    {
        $colMap = [
            1 => 'horario_segunda',
            2 => 'horario_terca',
            3 => 'horario_quarta',
            4 => 'horario_quinta',
            5 => 'horario_sexta',
            6 => 'horario_sabado',
            7 => 'horario_domingo',
        ];
        $col = $colMap[$diaSemana] ?? null;
        if ($col === null) {
            return false;
        }
        $horario = $row[$col] ?? null;
        if ($horario === null || $horario === '') {
            // Fallback feriados
            $horario = $row['horario_feriados'] ?? '';
        }
        $horario = trim((string) $horario);
        if (mb_strtolower($horario, 'UTF-8') === 'encerrado') {
            return false;
        }
        foreach (array_map('trim', explode(',', $horario)) as $range) {
            if ($range === '' || mb_strtolower($range, 'UTF-8') === 'encerrado') {
                continue;
            }
            if (preg_match('/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', $range, $m)) {
                $inicio = (int) $m[1] * 60 + (int) $m[2];
                $fim = (int) $m[3] * 60 + (int) $m[4];
                if ($fim < $inicio) {
                    $fim += 24 * 60;
                }
                if ($minutosAgora >= $inicio && $minutosAgora <= $fim) {
                    return true;
                }
            }
        }
        return false;
    }
}
