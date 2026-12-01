<?php

declare(strict_types=1);

namespace PpaCarris\Api\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use PpaCarris\Api\Config\App;

class CorsMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $config = App::getConfig();
        $cors = $config['cors'];

        $response = $handler->handle($request);

        $origin = $request->getHeaderLine('Origin');
        if (in_array('*', $cors['allowed_origins']) || in_array($origin, $cors['allowed_origins'])) {
            $response = $response->withHeader('Access-Control-Allow-Origin', $origin ?: '*');
        }
        $response = $response->withHeader('Access-Control-Allow-Methods', implode(', ', $cors['allowed_methods']));
        $response = $response->withHeader('Access-Control-Allow-Headers', implode(', ', $cors['allowed_headers']));
        $response = $response->withHeader('Access-Control-Max-Age', '86400');

        if ($request->getMethod() === 'OPTIONS') {
            return $response->withStatus(204);
        }

        return $response;
    }
}
