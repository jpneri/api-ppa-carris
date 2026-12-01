<?php

declare(strict_types=1);

namespace PpaCarris\Api\Xp;

use DateTimeInterface;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Tickets XP: leitura, crédito diário (máx. 80 ativos, Europe/Lisbon) e dedução.
 */
class XpTicketService
{
    public const MAX_TICKETS_ATIVOS = 80;

    private const TZ_LISBOA = 'Europe/Lisbon';

    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Repõe até 80 tickets ativos quando: (1) novo dia civil em Lisboa; ou (2) tabela sem linhas para o user
     * (recuperação após limpeza) mesmo que tickets_ultimo_credito_data já seja hoje.
     * Se já creditou hoje e ainda existem linhas em user_xp_tickets, não volta a inserir no mesmo dia.
     *
     * @return array{data_lisboa: string, adicionados: int, ativos_atuais: int, limite_ativos: int}
     */
    public function aplicarCreditoDiarioSeNecessario(int $userId): array
    {
        $hoje = $this->hojeLisboa();
        $limite = self::MAX_TICKETS_ATIVOS;

        $this->db->beginTransaction();
        try {
            $u = $this->db->fetchAssociative(
                'SELECT id, tickets_ultimo_credito_data FROM usuarios WHERE id = ? FOR UPDATE',
                [$userId]
            );
            if ($u === false) {
                throw new \Exception('Utilizador não encontrado', 404);
            }

            // DATE vindo do driver como DateTime ou como "Y-m-d H:i:s" — comparar só o dia civil.
            $ultimoCredito = $this->normalizarDataYmd($u['tickets_ultimo_credito_data'] ?? null);
            $totalRegistros = $this->contarTodosTicketsUser($userId);

            // Já correu o crédito hoje e ainda há histórico na tabela → não inserir de novo (nem a cada poll).
            if ($ultimoCredito === $hoje && $totalRegistros > 0) {
                $ativos = $this->contarAtivos($userId);
                $this->db->commit();

                return [
                    'data_lisboa' => $hoje,
                    'adicionados' => 0,
                    'ativos_atuais' => $ativos,
                    'limite_ativos' => $limite,
                ];
            }

            $ativosAntes = $this->contarAtivos($userId);
            $inserir = max(0, $limite - $ativosAntes);

            for ($i = 0; $i < $inserir; $i++) {
                $codigo = 'dc-' . $userId . '-' . $hoje . '-' . $i . '-' . bin2hex(random_bytes(6));
                $this->db->insert('user_xp_tickets', [
                    'user_id' => $userId,
                    'codigo_externo' => $codigo,
                    'titulo' => 'Crédito diário',
                    'descricao' => null,
                    'pontos_xp' => 0,
                    'xml_conteudo' => null,
                    'estado' => 'ativo',
                    'valido_de' => null,
                    'valido_ate' => null,
                ], [
                    'user_id' => \PDO::PARAM_INT,
                    'codigo_externo' => \PDO::PARAM_STR,
                    'titulo' => \PDO::PARAM_STR,
                    'descricao' => \PDO::PARAM_NULL,
                    'pontos_xp' => \PDO::PARAM_INT,
                    'xml_conteudo' => \PDO::PARAM_NULL,
                    'estado' => \PDO::PARAM_STR,
                    'valido_de' => \PDO::PARAM_NULL,
                    'valido_ate' => \PDO::PARAM_NULL,
                ]);
            }

            $this->db->update('usuarios', ['tickets_ultimo_credito_data' => $hoje], ['id' => $userId]);

            $ativosDepois = $this->contarAtivos($userId);
            $this->db->commit();

            return [
                'data_lisboa' => $hoje,
                'adicionados' => $inserir,
                'ativos_atuais' => $ativosDepois,
                'limite_ativos' => $limite,
            ];
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Marca os N tickets ativos mais antigos como usado (FIFO).
     *
     * @return array{deduzidos: int, ids: list<int>, ativos_restantes: int}
     */
    public function deduzirTicketsAtivos(int $userId, int $quantidade): array
    {
        if ($quantidade <= 0) {
            throw new \Exception('quantidade deve ser um inteiro positivo', 400);
        }
        if ($quantidade > 500) {
            throw new \Exception('quantidade excessiva (máximo 500 por pedido)', 400);
        }

        $q = $quantidade;

        $this->db->beginTransaction();
        try {
            $sql = 'SELECT id FROM user_xp_tickets WHERE user_id = ? AND estado = ? ORDER BY created_at ASC, id ASC LIMIT ' . $q . ' FOR UPDATE';
            $ids = $this->db->fetchFirstColumn($sql, [$userId, 'ativo'], [\PDO::PARAM_INT, \PDO::PARAM_STR]);
            $ids = array_map('intval', $ids);

            if (count($ids) < $q) {
                $this->db->rollBack();
                throw new \Exception(
                    'Tickets ativos insuficientes. Disponíveis: ' . count($ids) . ', pedidos: ' . $q . '.',
                    400
                );
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = array_fill(0, count($ids), \PDO::PARAM_INT);
            $types[] = \PDO::PARAM_INT;
            $types[] = \PDO::PARAM_STR;
            $params = array_merge($ids, [$userId, 'ativo']);
            $this->db->executeStatement(
                "UPDATE user_xp_tickets SET estado = 'usado' WHERE id IN ($placeholders) AND user_id = ? AND estado = ?",
                $params,
                $types
            );

            $this->db->commit();

            return [
                'deduzidos' => $q,
                'ids' => $ids,
                'ativos_restantes' => $this->contarAtivos($userId),
            ];
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPorUserId(int $userId, ?string $estado = null): array
    {
        $sql = 'SELECT id, user_id, codigo_externo, titulo, descricao, pontos_xp, xml_conteudo, estado, valido_de, valido_ate, created_at, updated_at
                FROM user_xp_tickets WHERE user_id = ?';
        $params = [$userId];
        $types = [\PDO::PARAM_INT];

        if ($estado !== null && $estado !== '') {
            $estadosValidos = ['ativo', 'usado', 'expirado', 'cancelado'];
            if (in_array($estado, $estadosValidos, true)) {
                $sql .= ' AND estado = ?';
                $params[] = $estado;
                $types[] = \PDO::PARAM_STR;
            }
        }

        $sql .= ' ORDER BY created_at DESC, id DESC';

        $rows = $this->db->fetchAllAssociative($sql, $params, $types);

        return array_map(fn (array $row) => $this->mapRow($row), $rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obterPorIdParaUser(int $ticketId, int $userId): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT id, user_id, codigo_externo, titulo, descricao, pontos_xp, xml_conteudo, estado, valido_de, valido_ate, created_at, updated_at
             FROM user_xp_tickets WHERE id = ? AND user_id = ?',
            [$ticketId, $userId],
            [\PDO::PARAM_INT, \PDO::PARAM_INT]
        );

        if ($row === false) {
            return null;
        }

        return $this->mapRow($row);
    }

    private function contarAtivos(int $userId): int
    {
        $n = $this->db->fetchOne(
            'SELECT COUNT(*) FROM user_xp_tickets WHERE user_id = ? AND estado = ?',
            [$userId, 'ativo'],
            [\PDO::PARAM_INT, \PDO::PARAM_STR]
        );

        return (int) $n;
    }

    private function contarTodosTicketsUser(int $userId): int
    {
        $n = $this->db->fetchOne(
            'SELECT COUNT(*) FROM user_xp_tickets WHERE user_id = ?',
            [$userId],
            [\PDO::PARAM_INT]
        );

        return (int) $n;
    }

    private function hojeLisboa(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TZ_LISBOA)))->format('Y-m-d');
    }

    /**
     * Alinha valor da coluna DATE/DATETIME da BD a Y-m-d para comparação com o dia em Lisboa.
     */
    private function normalizarDataYmd(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        $s = trim((string) $v);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $s, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'codigo_externo' => $row['codigo_externo'] !== null && $row['codigo_externo'] !== ''
                ? (string) $row['codigo_externo']
                : null,
            'titulo' => (string) $row['titulo'],
            'descricao' => $row['descricao'] !== null && $row['descricao'] !== ''
                ? (string) $row['descricao']
                : null,
            'pontos_xp' => (int) $row['pontos_xp'],
            'xml_conteudo' => $row['xml_conteudo'] !== null && $row['xml_conteudo'] !== ''
                ? (string) $row['xml_conteudo']
                : null,
            'estado' => (string) $row['estado'],
            'valido_de' => $this->formatDateTime($row['valido_de'] ?? null),
            'valido_ate' => $this->formatDateTime($row['valido_ate'] ?? null),
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    private function formatDateTime(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return (string) $v;
    }
}
