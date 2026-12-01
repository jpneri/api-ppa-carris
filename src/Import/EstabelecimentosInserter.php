<?php

declare(strict_types=1);

namespace PpaCarris\Api\Import;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Insere um registo na tabela estabelecimentos (campos do CSV mapeados).
 */
class EstabelecimentosInserter
{
    private Connection $db;

    private const COLUMNS = [
        'nome', 'morada', 'municipio_id', 'categoria_id', 'latitude', 'longitude',
        'telefone', 'email', 'reservas_app',
        'horario_segunda', 'horario_terca', 'horario_quarta', 'horario_quinta',
        'horario_sexta', 'horario_sabado', 'horario_domingo', 'horario_feriados',
        'foto_url', 'fotos_interior', 'fotos_exterior', 'fotos_cardapio',
        'fotos_pratos_bebidas', 'fotos_clientes',
        'acessibilidade', 'opcoes_servico', 'pagamentos', 'estacionamento',
        'comodidades', 'animais_estimacao', 'opcoes_menu', 'publico_alvo',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): void
    {
        $values = [];
        $params = [];
        foreach (self::COLUMNS as $col) {
            $values[] = ':' . $col;
            $params[$col] = $data[$col] ?? null;
        }
        $sql = 'INSERT INTO estabelecimentos (' . implode(', ', self::COLUMNS) . ') VALUES (' . implode(', ', $values) . ')';
        $this->db->executeStatement($sql, $params);
    }
}
