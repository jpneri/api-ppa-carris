<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Support;

use Psr\Http\Message\ResponseInterface as Response;
use Slim\Psr7\Response as SlimResponse;

final class AdminJson
{
    public static function ok($data, int $status = 200): Response
    {
        $response = new SlimResponse($status);
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public static function error(string $message, int $status = 400, string $errorCode = ''): Response
    {
        $body = [
            'error' => true,
            'message' => $message,
            'code' => $status,
        ];
        if ($errorCode !== '') {
            $body['error_code'] = $errorCode;
        }
        return self::ok($body, $status);
    }

    public static function pagination(array $items, int $total, int $page, int $perPage): array
    {
        return [
            'data' => $items,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
        ];
    }

    public static function pageParams($request): array
    {
        $q = $request->getQueryParams();
        $page = max(1, (int) ($q['page'] ?? 1));
        $perPage = (int) ($q['per_page'] ?? 20);
        if ($perPage < 1) {
            $perPage = 20;
        }
        if ($perPage > 100) {
            $perPage = 100;
        }
        $offset = ($page - 1) * $perPage;
        return [$page, $perPage, $offset, $q];
    }
}
