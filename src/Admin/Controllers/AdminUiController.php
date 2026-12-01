<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PpaCarris\Api\Config\App;

class AdminUiController
{
    private function render(Response $response, string $template, array $data = []): Response
    {
        $root = dirname(__DIR__, 3);
        $base = rtrim((string) App::env('APP_BASE_PATH', ''), '/');
        $data = array_merge([
            'base_path' => $base,
            'app_name' => 'PPA Admin',
            'api_admin_base' => $base . '/api/admin/v1',
            'assets_base' => $base . '/assets/admin',
            'title' => $data['title'] ?? 'PPA Admin',
            'page' => $data['page'] ?? '',
        ], $data);

        extract($data, EXTR_SKIP);
        ob_start();
        require $root . '/views/admin/' . $template;
        $html = ob_get_clean();
        $response->getBody()->write($html ?: '');
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function login(Request $request, Response $response): Response
    {
        return $this->render($response, 'login.php', ['title' => 'Login — PPA Admin']);
    }

    public function dashboard(Request $request, Response $response): Response
    {
        return $this->render($response, 'dashboard.php', ['title' => 'Visão Geral', 'page' => 'dashboard']);
    }

    public function estabelecimentos(Request $request, Response $response): Response
    {
        return $this->render($response, 'estabelecimentos.php', ['title' => 'Estabelecimentos', 'page' => 'estabelecimentos']);
    }

    public function pontosInteresse(Request $request, Response $response): Response
    {
        return $this->render($response, 'pontos_interesse.php', ['title' => 'Pontos de Interesse', 'page' => 'pontos-interesse']);
    }

    public function administradores(Request $request, Response $response): Response
    {
        return $this->render($response, 'administradores.php', ['title' => 'Administradores', 'page' => 'administradores']);
    }

    public function gerentes(Request $request, Response $response): Response
    {
        return $this->render($response, 'gerentes.php', ['title' => 'Gerentes', 'page' => 'gerentes']);
    }

    public function contasMunicipio(Request $request, Response $response): Response
    {
        return $this->render($response, 'contas_municipio.php', ['title' => 'Contas de Municípios', 'page' => 'contas-municipio']);
    }

    public function estatisticas(Request $request, Response $response): Response
    {
        return $this->render($response, 'estatisticas.php', ['title' => 'Estatísticas de Utilizadores', 'page' => 'estatisticas']);
    }

    public function home(Request $request, Response $response): Response
    {
        $base = rtrim((string) App::env('APP_BASE_PATH', ''), '/');
        return $response->withHeader('Location', $base . '/admin/dashboard')->withStatus(302);
    }
}
