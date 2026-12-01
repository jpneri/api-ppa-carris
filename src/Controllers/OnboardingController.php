<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Onboarding\OnboardingService;

class OnboardingController
{
    private OnboardingService $onboardingService;

    public function __construct()
    {
        $this->onboardingService = new OnboardingService();
    }

    /**
     * GET /api/v1/onboarding/options - Lista municípios e opções de frequência.
     * Requer Bearer JWT da tabela jwt_tokens para o utilizador (validado pelo AuthMiddleware).
     */
    public function getOptions(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado. Use Authorization: Bearer <JWT da tabela jwt_tokens>'], 401);
            }

            $this->onboardingService->ensureUserPreferences($userId);

            $data = $this->onboardingService->getSetupOptions();
            return $this->json($response, $data, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/onboarding/dados - Retorna user_preferences e user_indications do utilizador autenticado (requer Bearer token).
     */
    public function getDados(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }
            $data = $this->onboardingService->getUserOnboardingData($userId);
            return $this->json($response, $data, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * GET /api/v1/onboarding/preferences - Estado atual das preferências e etapa (requer auth).
     */
    public function getPreferences(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $this->onboardingService->ensureUserPreferences($userId);
            $preferences = $this->onboardingService->getPreferences($userId);

            return $this->json($response, ['user_preferences' => $preferences], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/onboarding/preferences - Atualização parcial por etapa (requer auth).
     * Body: qualquer subconjunto de { "frequent_ids": [], "interest_ids": [], "usage_frequency": "Option A" }.
     * Pelo menos um campo é obrigatório. Retorna o estado atualizado das preferências.
     */
    public function updatePreferences(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $data = [];

            if (array_key_exists('frequent_ids', $params)) {
                $frequentIds = $params['frequent_ids'];
                $data['frequent_ids'] = is_array($frequentIds) ? array_map('intval', $frequentIds) : [];
            }
            if (array_key_exists('interest_ids', $params)) {
                $interestIds = $params['interest_ids'];
                $data['interest_ids'] = is_array($interestIds) ? array_map('intval', $interestIds) : [];
            }
            if (array_key_exists('usage_frequency', $params)) {
                $data['usage_frequency'] = (string) $params['usage_frequency'];
            }

            if ($data === []) {
                return $this->json($response, ['message' => 'Envie pelo menos um campo: frequent_ids, interest_ids ou usage_frequency'], 400);
            }

            $preferences = $this->onboardingService->updatePreferencesPartial($userId, $data);

            return $this->json($response, ['user_preferences' => $preferences], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/onboarding/save - Guarda as preferências do onboarding (requer auth).
     * Body: { "frequent_ids": [1, 5, 10], "interest_ids": [2, 8], "usage_frequency": "Option A" } (todos opcionais para PATCH; aceita parcial).
     * Se body parcial: delega para updatePreferences. Se body completo: mantém savePreferences para compatibilidade.
     */
    public function save(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $hasFrequent = array_key_exists('frequent_ids', $params);
            $hasInterest = array_key_exists('interest_ids', $params);
            $hasFrequency = array_key_exists('usage_frequency', $params);

            if ($hasFrequent || $hasInterest || $hasFrequency) {
                $data = [];
                if ($hasFrequent) {
                    $frequentIds = $params['frequent_ids'];
                    $data['frequent_ids'] = is_array($frequentIds) ? array_map('intval', $frequentIds) : [];
                }
                if ($hasInterest) {
                    $interestIds = $params['interest_ids'];
                    $data['interest_ids'] = is_array($interestIds) ? array_map('intval', $interestIds) : [];
                }
                if ($hasFrequency) {
                    $data['usage_frequency'] = (string) $params['usage_frequency'];
                }
                $preferences = $this->onboardingService->updatePreferencesPartial($userId, $data);
                return $this->json($response, ['user_preferences' => $preferences], 200);
            }

            return $this->json($response, ['message' => 'Envie pelo menos um campo: frequent_ids, interest_ids ou usage_frequency'], 400);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/onboarding/search-places - Busca estabelecimentos por categoria e termo de busca (requer auth).
     * Body: { "categoria_id": 1, "morada_query": "pizza" } — categoria_id obrigatório, morada_query opcional.
     */
    public function searchPlaces(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $categoriaId = isset($params['categoria_id']) ? (int) $params['categoria_id'] : 0;
            $moradaQuery = isset($params['morada_query']) ? (string) $params['morada_query'] : '';

            if ($categoriaId <= 0) {
                return $this->json($response, ['message' => 'categoria_id é obrigatório'], 400);
            }

            $places = $this->onboardingService->searchPlaces($userId, $categoriaId, $moradaQuery);

            return $this->json($response, ['places' => $places], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * PATCH /api/v1/onboarding/status - Atualiza estado de onboarding (user_preferences e/ou user_indications).
     * Requer Bearer JWT. Body: { "user_preferences": { "onboarding_step": 1, "onboarding_status": "Pulado" }, "user_indications": [{ "ordem_fluxo": 1, "status": "Completado" }] }
     * user_preferences: onboarding_step obrigatório (0-3), onboarding_status opcional ('Pulado'|'Completado').
     * user_indications: opcional; array de { ordem_fluxo: 1|2|3, status: "Completado" }. Pelo menos um de user_preferences ou user_indications é obrigatório.
     */
    public function updateStatus(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $userPreferences = isset($params['user_preferences']) && is_array($params['user_preferences'])
                ? $params['user_preferences']
                : null;
            $userIndications = isset($params['user_indications']) && is_array($params['user_indications'])
                ? $params['user_indications']
                : null;

            if ($userPreferences === null && $userIndications === null) {
                return $this->json($response, [
                    'message' => 'Envie user_preferences e/ou user_indications. Em user_preferences, onboarding_step é obrigatório.',
                ], 400);
            }

            if ($userPreferences !== null && !array_key_exists('onboarding_step', $userPreferences)) {
                return $this->json($response, [
                    'message' => 'user_preferences requer onboarding_step (0, 1, 2 ou 3).',
                ], 400);
            }

            $data = $this->onboardingService->updateStatus($userId, $userPreferences, $userIndications);

            return $this->json($response, $data, 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    /**
     * POST /api/v1/onboarding/confirm-indication - Confirma uma indicação durante o onboarding (requer auth).
     * Body: { "local_id": 12, "ordem": 1 }
     */
    public function confirmIndication(Request $request, Response $response): Response
    {
        try {
            $user = $request->getAttribute('user');
            $userId = (int) ($user['user_id'] ?? $request->getAttribute('user_id') ?? 0);
            if ($userId <= 0) {
                return $this->json($response, ['message' => 'Não autenticado'], 401);
            }

            $params = $request->getParsedBody() ?? [];
            $localId = isset($params['local_id']) ? (int) $params['local_id'] : 0;
            $ordem = isset($params['ordem']) ? (int) $params['ordem'] : 0;

            if ($localId <= 0) {
                return $this->json($response, ['message' => 'local_id é obrigatório'], 400);
            }
            if ($ordem < 1 || $ordem > 3) {
                return $this->json($response, ['message' => 'ordem deve ser 1, 2 ou 3'], 400);
            }

            $result = $this->onboardingService->confirmIndication($userId, $localId, $ordem);

            return $this->json($response, [
                'message' => $result['completed'] ? 'Onboarding de indicações concluído!' : 'Indicação confirmada com sucesso',
                'next_step' => $result['next_step'],
                'completed' => $result['completed'],
            ], 200);
        } catch (\Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            return $this->json($response, ['message' => $e->getMessage()], $code);
        }
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
