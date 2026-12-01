<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\Database;

class ReservasController
{
    /**
     * POST /api/v1/reservas - Cria uma reserva para um estabelecimento.
     * Body (JSON): estabelecimento_id, data, hora, numero_pessoas, nome_responsavel, contacto_responsavel (ou contato_responsavel).
     * O utilizador é identificado pelo JWT. A reserva é gravada com status 'aguardando'. Requer JWT.
     */
    public function criar(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $estabelecimentoId = isset($params['estabelecimento_id']) ? (int) $params['estabelecimento_id'] : 0;
            $data = isset($params['data']) ? trim((string) $params['data']) : '';
            $hora = isset($params['hora']) ? trim((string) $params['hora']) : '';
            $numeroPessoas = isset($params['numero_pessoas']) ? (int) $params['numero_pessoas'] : 0;
            $nomeResponsavel = isset($params['nome_responsavel']) ? trim((string) $params['nome_responsavel']) : '';
            $contatoResponsavel = isset($params['contacto_responsavel'])
                ? trim((string) $params['contacto_responsavel'])
                : (isset($params['contato_responsavel']) ? trim((string) $params['contato_responsavel']) : '');

            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'estabelecimento_id é obrigatório e deve ser um número positivo'], 400);
            }
            if ($data === '') {
                return $this->json($response, ['message' => 'data é obrigatória (formato YYYY-MM-DD)'], 400);
            }
            if ($hora === '') {
                return $this->json($response, ['message' => 'hora é obrigatória (ex: 12:30 ou 12:30:00)'], 400);
            }
            if ($numeroPessoas <= 0) {
                return $this->json($response, ['message' => 'numero_pessoas é obrigatório e deve ser maior que zero'], 400);
            }
            if ($nomeResponsavel === '') {
                return $this->json($response, ['message' => 'nome_responsavel é obrigatório'], 400);
            }
            if ($contatoResponsavel === '') {
                return $this->json($response, ['message' => 'contacto_responsavel (ou contato_responsavel) é obrigatório'], 400);
            }

            $dataObj = \DateTime::createFromFormat('Y-m-d', $data);
            if ($dataObj === false) {
                return $this->json($response, ['message' => 'data deve estar no formato YYYY-MM-DD'], 400);
            }

            $horaNormalizada = $this->normalizarHora($hora);
            if ($horaNormalizada === null) {
                return $this->json($response, ['message' => 'hora inválida (use ex: 12:30 ou 12:30:00)'], 400);
            }

            $db = Database::getConnection();

            $existe = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ?',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );
            if (!$existe) {
                return $this->json($response, ['message' => 'Estabelecimento não encontrado'], 404);
            }

            $db->insert('reservas', [
                'empresa_id' => $estabelecimentoId,
                'usuario_id' => $userId,
                'data_reserva' => $data,
                'hora_reserva' => $horaNormalizada,
                'numero_pessoas' => $numeroPessoas,
                'nome_responsavel' => $nomeResponsavel,
                'contato_responsavel' => $contatoResponsavel,
                'status' => 'aguardando',
            ], [
                'empresa_id' => \PDO::PARAM_INT,
                'usuario_id' => \PDO::PARAM_INT,
                'numero_pessoas' => \PDO::PARAM_INT,
            ]);

            $id = (int) $db->lastInsertId();

            return $this->json($response, [
                'message' => 'Reserva criada com sucesso',
                'reserva' => [
                    'id' => $id,
                    'estabelecimento_id' => $estabelecimentoId,
                    'data' => $data,
                    'hora' => $horaNormalizada,
                    'numero_pessoas' => $numeroPessoas,
                    'nome_responsavel' => $nomeResponsavel,
                    'contacto_responsavel' => $contatoResponsavel,
                    'status' => 'aguardando',
                ],
            ], 201);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/reservas - Lista as reservas do utilizador autenticado.
     * Devolve apenas: id da reserva, data e hora da reserva, status, e dados do estabelecimento (nome, endereço, telefone, foto, latitude, longitude). Requer JWT.
     */
    public function listar(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $db = Database::getConnection();
            $rows = $db->fetchAllAssociative(
                'SELECT
                    r.id,
                    r.data_reserva,
                    r.hora_reserva,
                    r.status,
                    e.id AS empresa_id,
                    e.nome AS nome_empresa,
                    e.morada AS endereco,
                    e.telefone AS telefone_empresa,
                    e.latitude,
                    e.longitude,
                    (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto
                FROM reservas r
                INNER JOIN estabelecimentos e ON e.id = r.empresa_id
                WHERE r.usuario_id = ?
                ORDER BY r.data_reserva DESC, r.hora_reserva DESC',
                [$userId],
                [\PDO::PARAM_INT]
            );

            $reservas = [];
            foreach ($rows as $row) {
                $reservas[] = [
                    'id' => (int) $row['id'],
                    'data_reserva' => $row['data_reserva'],
                    'hora_reserva' => $row['hora_reserva'],
                    'status' => $row['status'] ?? 'aguardando',
                    'estabelecimento' => [
                        'id' => (int) $row['empresa_id'],
                        'nome' => $row['nome_empresa'] ?? '',
                        'endereco' => $row['endereco'] ?? '',
                        'telefone' => $row['telefone_empresa'] ?? null,
                        'latitude' => isset($row['latitude']) && $row['latitude'] !== null && $row['latitude'] !== '' ? (float) $row['latitude'] : null,
                        'longitude' => isset($row['longitude']) && $row['longitude'] !== null && $row['longitude'] !== '' ? (float) $row['longitude'] : null,
                        'foto' => $row['foto'] ?? null,
                    ],
                ];
            }

            return $this->json($response, ['reservas' => $reservas], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/estabelecimentos/{id}/reservas - Lista as reservas do estabelecimento (para gerente/dono).
     * Verifica se o JWT é o utilizador associado (id_usuario) do estabelecimento. Devolve id, data_reserva, hora_reserva,
     * status, nome_responsavel, contato_responsavel, numero_pessoas e objeto estabelecimento. Requer JWT.
     */
    public function listarPorEstabelecimento(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $estabelecimentoId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($estabelecimentoId <= 0) {
                return $this->json($response, ['message' => 'ID do estabelecimento é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $podeGerir = $db->fetchOne(
                'SELECT 1 FROM estabelecimentos WHERE id = ? AND id_usuario = ?',
                [$estabelecimentoId, $userId],
                [\PDO::PARAM_INT, \PDO::PARAM_INT]
            );
            if (!$podeGerir) {
                return $this->json($response, ['message' => 'Sem permissão para listar reservas deste estabelecimento'], 403);
            }

            $rows = $db->fetchAllAssociative(
                'SELECT
                    r.id,
                    r.data_reserva,
                    r.hora_reserva,
                    r.status,
                    r.nome_responsavel,
                    r.contato_responsavel,
                    r.numero_pessoas,
                    e.id AS empresa_id,
                    e.nome AS nome_empresa,
                    e.morada AS endereco,
                    e.telefone AS telefone_empresa,
                    e.latitude,
                    e.longitude,
                    (SELECT fe.link FROM fotos_estabelecimento fe WHERE fe.estabelecimento_id = e.id AND fe.tipo_foto = \'principal\' LIMIT 1) AS foto
                FROM reservas r
                INNER JOIN estabelecimentos e ON e.id = r.empresa_id
                WHERE r.empresa_id = ?
                ORDER BY r.data_reserva DESC, r.hora_reserva DESC',
                [$estabelecimentoId],
                [\PDO::PARAM_INT]
            );

            $reservas = [];
            foreach ($rows as $row) {
                $reservas[] = [
                    'id' => (int) $row['id'],
                    'data_reserva' => $row['data_reserva'],
                    'hora_reserva' => $row['hora_reserva'],
                    'status' => $row['status'] ?? 'aguardando',
                    'nome_responsavel' => $row['nome_responsavel'] ?? '',
                    'contato_responsavel' => $row['contato_responsavel'] ?? '',
                    'numero_pessoas' => (int) ($row['numero_pessoas'] ?? 0),
                    'estabelecimento' => [
                        'id' => (int) $row['empresa_id'],
                        'nome' => $row['nome_empresa'] ?? '',
                        'endereco' => $row['endereco'] ?? '',
                        'telefone' => $row['telefone_empresa'] ?? null,
                        'latitude' => isset($row['latitude']) && $row['latitude'] !== null && $row['latitude'] !== '' ? (float) $row['latitude'] : null,
                        'longitude' => isset($row['longitude']) && $row['longitude'] !== null && $row['longitude'] !== '' ? (float) $row['longitude'] : null,
                        'foto' => $row['foto'] ?? null,
                    ],
                ];
            }

            return $this->json($response, ['reservas' => $reservas], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private const STATUS_RESERVA_VALIDOS = ['aguardando', 'confirmado', 'cancelado'];

    /**
     * PATCH /api/v1/reservas/{id} - Atualiza uma reserva.
     * Dono da reserva: body com data, hora, numero_pessoas, nome_responsavel, contacto_responsavel (e opcionalmente status).
     * Gerente do estabelecimento: apenas status no body (ex.: "confirmado"). Requer JWT.
     */
    public function atualizar(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $reservaId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($reservaId <= 0) {
                return $this->json($response, ['message' => 'ID da reserva é obrigatório'], 400);
            }

            $params = $request->getParsedBody() ?? [];
            $db = Database::getConnection();

            $reserva = $db->fetchAssociative(
                'SELECT id, usuario_id, empresa_id, data_reserva, hora_reserva, numero_pessoas, nome_responsavel, contato_responsavel, status FROM reservas WHERE id = ?',
                [$reservaId],
                [\PDO::PARAM_INT]
            );
            if ($reserva === false) {
                return $this->json($response, ['message' => 'Reserva não encontrada'], 404);
            }

            $isOwner = (int) $reserva['usuario_id'] === $userId;
            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [$reserva['empresa_id']],
                [\PDO::PARAM_INT]
            );
            $isManager = $idUsuarioEstab !== false && (int) $idUsuarioEstab === $userId;

            if (!$isOwner && !$isManager) {
                return $this->json($response, ['message' => 'Não tem permissão para alterar esta reserva'], 403);
            }

            $novoStatus = null;
            if (array_key_exists('status', $params)) {
                $s = is_string($params['status']) ? trim($params['status']) : (string) $params['status'];
                if (!\in_array($s, self::STATUS_RESERVA_VALIDOS, true)) {
                    return $this->json($response, ['message' => 'status inválido (use aguardando, confirmado ou cancelado)'], 400);
                }
                $novoStatus = $s;
            }

            // Gerente: só pode alterar status
            if ($isManager && !$isOwner) {
                if ($novoStatus === null) {
                    return $this->json($response, ['message' => 'O gerente só pode atualizar o status da reserva'], 400);
                }
                $db->update('reservas', ['status' => $novoStatus], ['id' => $reservaId], ['id' => \PDO::PARAM_INT]);
                return $this->json($response, [
                    'message' => 'Reserva atualizada com sucesso',
                    'reserva' => [
                        'id' => $reservaId,
                        'estabelecimento_id' => (int) $reserva['empresa_id'],
                        'status' => $novoStatus,
                    ],
                ], 200);
            }

            // Dono: atualização completa ou só status
            if ($novoStatus !== null && !$this->bodyTemCamposReserva($params)) {
                $db->update('reservas', ['status' => $novoStatus], ['id' => $reservaId], ['id' => \PDO::PARAM_INT]);
                return $this->json($response, [
                    'message' => 'Reserva atualizada com sucesso',
                    'reserva' => [
                        'id' => $reservaId,
                        'estabelecimento_id' => (int) $reserva['empresa_id'],
                        'data' => $reserva['data_reserva'],
                        'hora' => $reserva['hora_reserva'],
                        'numero_pessoas' => (int) $reserva['numero_pessoas'],
                        'nome_responsavel' => $reserva['nome_responsavel'],
                        'contacto_responsavel' => $reserva['contato_responsavel'],
                        'status' => $novoStatus,
                    ],
                ], 200);
            }

            $data = isset($params['data']) ? trim((string) $params['data']) : '';
            $hora = isset($params['hora']) ? trim((string) $params['hora']) : '';
            $numeroPessoas = isset($params['numero_pessoas']) ? (int) $params['numero_pessoas'] : 0;
            $nomeResponsavel = isset($params['nome_responsavel']) ? trim((string) $params['nome_responsavel']) : '';
            $contatoResponsavel = isset($params['contacto_responsavel'])
                ? trim((string) $params['contacto_responsavel'])
                : (isset($params['contato_responsavel']) ? trim((string) $params['contato_responsavel']) : '');

            if ($data === '') {
                return $this->json($response, ['message' => 'data é obrigatória (formato YYYY-MM-DD)'], 400);
            }
            if ($hora === '') {
                return $this->json($response, ['message' => 'hora é obrigatória (ex: 12:30 ou 12:30:00)'], 400);
            }
            if ($numeroPessoas <= 0) {
                return $this->json($response, ['message' => 'numero_pessoas é obrigatório e deve ser maior que zero'], 400);
            }
            if ($nomeResponsavel === '') {
                return $this->json($response, ['message' => 'nome_responsavel é obrigatório'], 400);
            }
            if ($contatoResponsavel === '') {
                return $this->json($response, ['message' => 'contacto_responsavel (ou contato_responsavel) é obrigatório'], 400);
            }

            $dataObj = \DateTime::createFromFormat('Y-m-d', $data);
            if ($dataObj === false) {
                return $this->json($response, ['message' => 'data deve estar no formato YYYY-MM-DD'], 400);
            }

            $horaNormalizada = $this->normalizarHora($hora);
            if ($horaNormalizada === null) {
                return $this->json($response, ['message' => 'hora inválida (use ex: 12:30 ou 12:30:00)'], 400);
            }

            $updateData = [
                'data_reserva' => $data,
                'hora_reserva' => $horaNormalizada,
                'numero_pessoas' => $numeroPessoas,
                'nome_responsavel' => $nomeResponsavel,
                'contato_responsavel' => $contatoResponsavel,
                'status' => $novoStatus ?? 'aguardando',
            ];

            $db->update(
                'reservas',
                $updateData,
                ['id' => $reservaId],
                ['id' => \PDO::PARAM_INT, 'numero_pessoas' => \PDO::PARAM_INT]
            );

            return $this->json($response, [
                'message' => 'Reserva atualizada com sucesso',
                'reserva' => [
                    'id' => $reservaId,
                    'estabelecimento_id' => (int) $reserva['empresa_id'],
                    'data' => $data,
                    'hora' => $horaNormalizada,
                    'numero_pessoas' => $numeroPessoas,
                    'nome_responsavel' => $nomeResponsavel,
                    'contacto_responsavel' => $contatoResponsavel,
                    'status' => $updateData['status'],
                ],
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function bodyTemCamposReserva(array $params): bool
    {
        $campos = ['data', 'hora', 'numero_pessoas', 'nome_responsavel', 'contacto_responsavel', 'contato_responsavel'];
        foreach ($campos as $c) {
            if (array_key_exists($c, $params) && $params[$c] !== '' && $params[$c] !== null) {
                return true;
            }
        }
        return false;
    }

    /**
     * POST /api/v1/reservas/{id}/cancelar - Cancela uma reserva.
     * Define status para 'cancelado'. Pode cancelar o dono da reserva ou o gerente do estabelecimento (id_usuario). Requer JWT.
     */
    public function cancelar(Request $request, Response $response, array $args): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Utilizador não autenticado'], 401);
            }

            $reservaId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($reservaId <= 0) {
                return $this->json($response, ['message' => 'ID da reserva é obrigatório'], 400);
            }

            $db = Database::getConnection();

            $reserva = $db->fetchAssociative(
                'SELECT id, usuario_id, empresa_id FROM reservas WHERE id = ?',
                [$reservaId],
                [\PDO::PARAM_INT]
            );
            if ($reserva === false) {
                return $this->json($response, ['message' => 'Reserva não encontrada'], 404);
            }

            $isOwner = (int) $reserva['usuario_id'] === $userId;
            $idUsuarioEstab = $db->fetchOne(
                'SELECT id_usuario FROM estabelecimentos WHERE id = ?',
                [$reserva['empresa_id']],
                [\PDO::PARAM_INT]
            );
            $isManager = $idUsuarioEstab !== false && $idUsuarioEstab !== null && (int) $idUsuarioEstab === $userId;

            if (!$isOwner && !$isManager) {
                return $this->json($response, ['message' => 'Não tem permissão para cancelar esta reserva'], 403);
            }

            $db->update(
                'reservas',
                ['status' => 'cancelado'],
                ['id' => $reservaId],
                ['id' => \PDO::PARAM_INT]
            );

            return $this->json($response, [
                'message' => 'Reserva cancelada com sucesso',
                'reserva' => [
                    'id' => $reservaId,
                    'status' => 'cancelado',
                ],
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function normalizarHora(string $hora): ?string
    {
        $formats = ['H:i', 'H:i:s', 'G:i', 'G:i:s'];
        foreach ($formats as $fmt) {
            $dt = \DateTime::createFromFormat($fmt, $hora);
            if ($dt !== false) {
                return $dt->format('H:i:s');
            }
        }
        return null;
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
