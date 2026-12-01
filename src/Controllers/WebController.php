<?php

declare(strict_types=1);

namespace PpaCarris\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Auth\AuthService;
use PpaCarris\Api\Config\App;
use PpaCarris\Api\View\View;

class WebController
{
    private View $view;
    private AuthService $authService;

    public function __construct()
    {
        $viewsPath = dirname(__DIR__, 2) . '/views';
        $this->view = new View($viewsPath);
        $this->authService = new AuthService();
    }

    /**
     * GET /verify?token=... - Valida o token do e-mail via AuthService::verifyToken (lógica centralizada).
     * Se a validação for bem-sucedida: gera o JWT. Se existir after_verify_redirect_url na config,
     * redireciona para essa URL com o token como parâmetro (ex: app://login?token=JWT ou
     * https://dashboard.com?token=JWT) para o App capturar e autenticar. Caso contrário, mostra a página de sucesso.
     */
    public function verifyPage(Request $request, Response $response): Response
    {
        $token = $request->getQueryParams()['token'] ?? null;
        if ($token === null || $token === '') {
            $html = $this->view->render('verify-invalid', []);
            $response->getBody()->write($html);
            return $response->withStatus(400)->withHeader('Content-Type', 'text/html; charset=UTF-8');
        }

        try {
            $result = $this->authService->verifyToken((string) $token);
            $jwt = $result['token'];
            $config = App::getConfig();
            $redirectUrl = $config['auth_link']['after_verify_redirect_url'] ?? '';

            if ($redirectUrl !== '') {
                $separator = str_contains($redirectUrl, '?') ? '&' : '?';
                $location = $redirectUrl . $separator . 'token=' . rawurlencode($jwt);
                return $response->withHeader('Location', $location)->withStatus(302);
            }

            $nome = $result['user']['nome'] ?? $result['user']['email'] ?? 'Utilizador';
            $html = $this->view->render('verify-success', ['nome' => $nome, 'jwt' => $jwt]);
            $response->getBody()->write($html);
            return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
        } catch (\Throwable $e) {
            $html = $this->view->render('verify-error', ['msg' => $e->getMessage()]);
            $response->getBody()->write($html);
            return $response->withStatus(401)->withHeader('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    /**
     * GET /sucesso - Página de acesso liberado.
     */
    public function successPage(Request $request, Response $response): Response
    {
        $html = $this->view->render('sucesso', []);
        $response->getBody()->write($html);
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }
}
