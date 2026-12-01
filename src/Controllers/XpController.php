<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Xp\XpService;
use PpaCarris\Api\Xp\XpTicketService;

class XpController
{
    private XpService $xpService;
    private XpTicketService $xpTicketService;

    public function __construct()
    {
        $this->xpService = new XpService();
        $this->xpTicketService = new XpTicketService();
    }

    /**
     * GET /api/v1/xp/saldo - Retorna o saldo atual de XP do utilizador autenticado.
     */
    public function getSaldo(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $saldo = $this->xpService->getSaldo($userId);
            return $this->json($response, ['saldo' => $saldo], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/contagem - Retorna quantas transações o utilizador tem para um tipo (por id).
     * Query: referencia_tipo_id (obrigatório, int), ex.: ?referencia_tipo_id=2.
     */
    public function getContagem(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getQueryParams();
            $referenciaTipoId = isset($params['referencia_tipo_id']) ? (int) $params['referencia_tipo_id'] : 0;
            if ($referenciaTipoId <= 0) {
                return $this->json($response, ['message' => 'referencia_tipo_id é obrigatório na query (ex.: ?referencia_tipo_id=2)'], 400);
            }

            $contagem = $this->xpService->getContagemPorReferenciaTipoId($userId, $referenciaTipoId);
            return $this->json($response, [
                'referencia_tipo_id' => $referenciaTipoId,
                'contagem' => $contagem,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/transacoes - Lista o histórico de transações de XP (paginado).
     * Query: page (opcional, default 1), per_page (opcional, default 20, max 100).
     */
    public function getTransacoes(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getQueryParams();
            $page = isset($params['page']) ? (int) $params['page'] : 1;
            $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 20;

            $data = $this->xpService->getTransacoes($userId, $page, $perPage);
            return $this->json($response, $data, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/xp/adicionar - Adiciona pontos ao utilizador (crédito).
     * Body: pontos (obrigatório), referencia_tipo_id (obrigatório, int), referencia_entidade_id (opcional, int).
     */
    public function adicionar(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $pontos = isset($params['pontos']) ? (int) $params['pontos'] : 0;
            $referenciaTipoId = isset($params['referencia_tipo_id']) ? (int) $params['referencia_tipo_id'] : 0;
            $referenciaEntidadeId = isset($params['referencia_entidade_id']) ? (int) $params['referencia_entidade_id'] : null;
            if ($referenciaEntidadeId !== null && $referenciaEntidadeId <= 0) {
                $referenciaEntidadeId = null;
            }

            if ($pontos <= 0) {
                return $this->json($response, ['message' => 'pontos é obrigatório e deve ser um inteiro positivo'], 400);
            }
            if ($referenciaTipoId <= 0) {
                return $this->json($response, ['message' => 'referencia_tipo_id é obrigatório e deve ser um id válido de xp_referencia_tipo'], 400);
            }

            $result = $this->xpService->adicionar($userId, $pontos, $referenciaTipoId, $referenciaEntidadeId);

            return $this->json($response, [
                'message' => 'Pontos adicionados',
                'pontos' => $pontos,
                'saldo_atual' => $result['saldo_atual'],
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/xp/remover - Remove pontos do utilizador (débito). Não permite saldo negativo.
     * Body: pontos (obrigatório), referencia_tipo_id (obrigatório, int), referencia_entidade_id (opcional, int).
     */
    public function remover(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $pontos = isset($params['pontos']) ? (int) $params['pontos'] : 0;
            $referenciaTipoId = isset($params['referencia_tipo_id']) ? (int) $params['referencia_tipo_id'] : 0;
            $referenciaEntidadeId = isset($params['referencia_entidade_id']) ? (int) $params['referencia_entidade_id'] : null;
            if ($referenciaEntidadeId !== null && $referenciaEntidadeId <= 0) {
                $referenciaEntidadeId = null;
            }

            if ($pontos <= 0) {
                return $this->json($response, ['message' => 'pontos é obrigatório e deve ser um inteiro positivo'], 400);
            }
            if ($referenciaTipoId <= 0) {
                return $this->json($response, ['message' => 'referencia_tipo_id é obrigatório e deve ser um id válido de xp_referencia_tipo'], 400);
            }

            $result = $this->xpService->remover($userId, $pontos, $referenciaTipoId, $referenciaEntidadeId);

            return $this->json($response, [
                'message' => 'Pontos removidos',
                'pontos' => $pontos,
                'saldo_atual' => $result['saldo_atual'],
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/percurso-semanal/elementos - Lista elementos do percurso semanal (id, label, pontos, ordem).
     */
    public function getElementosPercursoSemanal(Request $request, Response $response): Response
    {
        try {
            $elementos = $this->xpService->getElementosPercursoSemanal();
            return $this->json($response, $elementos, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/percurso-semanal/concluidos - Lista os referencia_tipo_id concluídos na semana atual.
     */
    public function getConcluidosSemanaAtual(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $concluidos = $this->xpService->getConcluidosSemanaAtual($userId);
            return $this->json($response, ['concluidos' => $concluidos], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/nivel - Dados para o card de perfil: saldo, próximo marco e título.
     */
    public function getNivel(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $data = $this->xpService->getNivel($userId);
            return $this->json($response, $data, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/tickets — Lista tickets XP do utilizador autenticado (conteúdo da BD).
     * Query opcional: estado=ativo|usado|expirado|cancelado.
     */
    public function listTickets(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getQueryParams();
            $estado = isset($params['estado']) && is_string($params['estado']) ? trim($params['estado']) : null;
            if ($estado === '') {
                $estado = null;
            }

            $creditoDiario = $this->xpTicketService->aplicarCreditoDiarioSeNecessario($userId);
            $tickets = $this->xpTicketService->listarPorUserId($userId, $estado);
            return $this->json($response, [
                'tickets' => $tickets,
                'credito_diario' => $creditoDiario,
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/xp/tickets/{id} — Detalhe de um ticket XP se pertencer ao utilizador autenticado.
     */
    public function getTicket(Request $request, Response $response, array $args): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $ticketId = isset($args['id']) ? (int) $args['id'] : 0;
            if ($ticketId <= 0) {
                return $this->json($response, ['message' => 'id inválido'], 400);
            }

            $creditoDiario = $this->xpTicketService->aplicarCreditoDiarioSeNecessario($userId);
            $ticket = $this->xpTicketService->obterPorIdParaUser($ticketId, $userId);
            if ($ticket === null) {
                return $this->json($response, ['message' => 'Ticket não encontrado'], 404);
            }

            $ticket['credito_diario'] = $creditoDiario;

            return $this->json($response, $ticket, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/xp/tickets/deduzir — Marca N tickets ativos como usado (FIFO). Não corre crédito diário.
     * Body: quantidade (int, obrigatório, 1–500).
     */
    public function deduzirTickets(Request $request, Response $response): Response
    {
        try {
            $userId = $this->getUserId($request);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $quantidade = isset($params['quantidade']) ? (int) $params['quantidade'] : 0;

            $result = $this->xpTicketService->deduzirTicketsAtivos($userId, $quantidade);

            return $this->json($response, array_merge(
                ['message' => 'Tickets deduzidos'],
                $result
            ), 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function getUserId(Request $request): int
    {
        $user = $request->getAttribute('user');
        return (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
