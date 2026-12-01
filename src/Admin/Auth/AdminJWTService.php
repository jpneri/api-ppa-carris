<?php

declare(strict_types=1);

namespace PpaCarris\Api\Admin\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;
use PpaCarris\Api\Config\App;
use PpaCarris\Api\Config\Database;
use Doctrine\DBAL\Connection;

class AdminJWTService
{
    private string $secret;
    private string $algorithm;
    private int $expiration;
    private Connection $db;

    public function __construct()
    {
        $config = App::getConfig();
        $this->secret = $config['admin_jwt']['secret'];
        $this->algorithm = $config['admin_jwt']['algorithm'];
        $this->expiration = $config['admin_jwt']['expiration'];
        $this->db = Database::getConnection();
    }

    public function getExpirationSeconds(): int
    {
        return $this->expiration;
    }

    public function generateToken(array $admin): string
    {
        $adminId = (int) ($admin['id'] ?? 0);
        if ($adminId <= 0) {
            throw new \Exception('ID de admin inválido', 500);
        }

        $jti = bin2hex(random_bytes(32));
        $jtiHash = strtolower(hash('sha256', $jti));
        $now = time();

        $payload = [
            'iss' => 'ppa-carris-admin',
            'aud' => 'ppa-carris-admin',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->expiration,
            'jti' => $jti,
            'typ' => 'admin',
            'data' => [
                'admin_id' => $adminId,
                'email' => $admin['email'],
                'role' => $admin['role'],
                'municipio_id' => $admin['municipio_id'] !== null ? (int) $admin['municipio_id'] : null,
                'nome' => $admin['nome'],
                'typ' => 'admin',
            ],
        ];

        $token = JWT::encode($payload, $this->secret, $this->algorithm);

        $this->db->insert('admin_jwt_tokens', [
            'admin_id' => $adminId,
            'jti_hash' => $jtiHash,
        ]);

        $tokens = $this->db->fetchAllAssociative(
            'SELECT id FROM admin_jwt_tokens WHERE admin_id = ? ORDER BY created_at DESC',
            [$adminId]
        );
        if (count($tokens) > 1) {
            $keepId = (int) $tokens[0]['id'];
            $this->db->executeStatement(
                'DELETE FROM admin_jwt_tokens WHERE admin_id = ? AND id != ?',
                [$adminId, $keepId]
            );
        }

        return $token;
    }

    public function validateToken(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, $this->algorithm));
            $decodedArray = $this->objectToArray($decoded);

            if (($decodedArray['typ'] ?? '') !== 'admin') {
                throw new \Exception('Token inválido: não é token de admin', 401);
            }

            $data = $decodedArray['data'] ?? [];
            if (!is_array($data)) {
                $data = [];
            }
            $adminId = $data['admin_id'] ?? null;
            $jti = $decodedArray['jti'] ?? null;
            if (!$adminId || !$jti) {
                throw new \Exception('Token inválido', 401);
            }

            $jtiHash = strtolower(hash('sha256', (string) $jti));
            $exists = $this->db->fetchOne(
                'SELECT COUNT(*) FROM admin_jwt_tokens WHERE admin_id = ? AND jti_hash = ?',
                [$adminId, $jtiHash]
            );
            if ((int) $exists === 0) {
                throw new \Exception('Token inválido: sessão terminada', 401);
            }

            $ativo = $this->db->fetchOne('SELECT ativo FROM admin_users WHERE id = ?', [$adminId]);
            if ((int) $ativo !== 1) {
                throw new \Exception('Conta desativada', 401);
            }

            return $decodedArray;
        } catch (ExpiredException $e) {
            throw new \Exception('Token expirado', 401);
        } catch (SignatureInvalidException $e) {
            throw new \Exception('Token inválido', 401);
        } catch (BeforeValidException $e) {
            throw new \Exception('Token ainda não é válido', 401);
        } catch (\Exception $e) {
            if (str_starts_with($e->getMessage(), 'Token') || str_starts_with($e->getMessage(), 'Conta')) {
                throw $e;
            }
            throw new \Exception('Token malformado', 401);
        }
    }

    public function invalidateToken(string $token): void
    {
        $decoded = $this->validateToken($token);
        $data = $decoded['data'] ?? [];
        $adminId = is_array($data) ? ($data['admin_id'] ?? null) : null;
        $jti = $decoded['jti'] ?? null;
        if (!$adminId || !$jti) {
            throw new \Exception('Token inválido', 401);
        }
        $jtiHash = strtolower(hash('sha256', (string) $jti));
        $this->db->delete('admin_jwt_tokens', [
            'admin_id' => $adminId,
            'jti_hash' => $jtiHash,
        ]);
    }

    public function extractTokenFromHeader(string $authorizationHeader): ?string
    {
        if ($authorizationHeader === '' || !str_starts_with($authorizationHeader, 'Bearer ')) {
            return null;
        }
        return substr($authorizationHeader, 7);
    }

    private function objectToArray($obj): array
    {
        if (is_object($obj)) {
            $obj = (array) $obj;
        }
        if (!is_array($obj)) {
            return [];
        }
        $result = [];
        foreach ($obj as $key => $value) {
            $result[$key] = (is_object($value) || is_array($value)) ? $this->objectToArray($value) : $value;
        }
        return $result;
    }
}
