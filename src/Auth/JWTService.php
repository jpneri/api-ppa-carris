<?php

declare(strict_types=1);

namespace PpaCarris\Api\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;
use PpaCarris\Api\Config\App;
use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

class JWTService
{
    private string $secret;
    private string $algorithm;
    private int $expiration;
    private Connection $db;

    public function __construct()
    {
        $config = App::getConfig();
        $this->secret = $config['jwt']['secret'];
        $this->algorithm = $config['jwt']['algorithm'];
        $this->expiration = $config['jwt']['expiration'];
        $this->db = Database::getConnection();
    }

    /**
     * Gera um token JWT para o utilizador.
     * Quando um novo token é gerado, deleta todos os tokens anteriores do mesmo utilizador (exceto o mais recente).
     */
    public function generateToken(array $user): string
    {
        // Validação inicial do utilizador
        $userId = (int) $user['id'];
        if ($userId <= 0) {
            throw new \Exception('ID de utilizador inválido', 500);
        }

        // Gera o JWT ID único e seu hash
        $jti = bin2hex(random_bytes(32)); // JWT ID único
        $jtiHash = strtolower(hash('sha256', $jti)); // Hash do JWT ID para armazenamento seguro (sempre em minúsculas)
        
        // Cria o payload do token JWT
        $now = time();
        $payload = [
            'iss' => 'ppa-carris-api',
            'aud' => 'ppa-carris-api',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->expiration,
            'jti' => $jti, // JWT ID em texto plano no token (necessário para validação)
            'data' => [
                'user_id' => $userId,
                'email' => $user['email'],
            ],
        ];

        // Cria o token JWT
        $token = JWT::encode($payload, $this->secret, $this->algorithm);

        try {
            $this->db->beginTransaction();
            
            try {
                $this->db->insert('jwt_tokens', [
                    'user_id' => $userId,
                    'jti_hash' => $jtiHash,
                ]);

                $tokens = $this->db->fetchAllAssociative(
                    'SELECT id, jti_hash, created_at FROM jwt_tokens WHERE user_id = ? ORDER BY created_at DESC',
                    [$userId]
                );

                if (count($tokens) > 1) {
                    $mostRecentTokenId = (int) $tokens[0]['id'];
                    $this->db->executeStatement(
                        'DELETE FROM jwt_tokens WHERE user_id = ? AND id != ?',
                        [$userId, $mostRecentTokenId]
                    );
                }

                $this->db->commit();
            } catch (\Exception $e) {
                $this->db->rollBack();
                throw $e;
            }
        } catch (\Doctrine\DBAL\Exception $e) {
            $errorMessage = $e->getMessage();
            throw new \Exception('Erro ao gerenciar tokens JWT: ' . $errorMessage, 500);
        }

        return $token;
    }

    /**
     * Valida e decodifica um token JWT
     * Verifica se o token é o mais recente válido para o utilizador
     */
    public function validateToken(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, $this->algorithm));
            $decodedArray = $this->objectToArray($decoded);
            
            // Obtém o user_id do token
            $userData = $decodedArray['data'] ?? [];
            $userId = is_array($userData) ? ($userData['user_id'] ?? null) : null;
            
            if (!$userId) {
                throw new \Exception('Token inválido: sem identificação de utilizador', 401);
            }
            
            // Verifica se o token tem jti
            $jti = $decodedArray['jti'] ?? null;
            
            if (!$jti) {
                throw new \Exception('Token inválido: token antigo foi substituído', 401);
            }
            
            // Calcula o hash do jti do token
            $jtiHash = strtolower(hash('sha256', $jti));
            
            // Verifica se o token existe na tabela jwt_tokens (não foi deletado)
            $tokenExists = $this->db->fetchOne(
                'SELECT COUNT(*) FROM jwt_tokens WHERE user_id = ? AND jti_hash = ?',
                [$userId, $jtiHash]
            );
            
            if ($tokenExists == 0) {
                throw new \Exception('Token inválido: token foi deletado ou substituído', 401);
            }
            
            return $decodedArray;
        } catch (ExpiredException $e) {
            throw new \Exception('Token expirado', 401);
        } catch (SignatureInvalidException $e) {
            throw new \Exception('Token inválido', 401);
        } catch (BeforeValidException $e) {
            throw new \Exception('Token ainda não é válido', 401);
        } catch (\Exception $e) {
            // Se já é uma exceção nossa com código 401, relança
            if (strpos($e->getMessage(), 'Token inválido') === 0) {
                throw $e;
            }
            throw new \Exception('Token malformado', 401);
        }
    }

    /**
     * Invalida o token atual (logout). Remove o registo de jwt_tokens para que o token deixe de ser aceite.
     * O token deve ser válido e não expirado. Após chamar, o utilizador precisa de fazer login novamente.
     */
    public function invalidateToken(string $token): void
    {
        $decoded = $this->validateToken($token);
        $userData = $decoded['data'] ?? [];
        $userId = is_array($userData) ? ($userData['user_id'] ?? null) : null;
        $jti = $decoded['jti'] ?? null;
        if (!$userId || !$jti) {
            throw new \Exception('Token inválido', 401);
        }
        $jtiHash = strtolower(hash('sha256', $jti));
        $this->db->delete('jwt_tokens', [
            'user_id' => $userId,
            'jti_hash' => $jtiHash,
        ], ['user_id' => \PDO::PARAM_INT]);
    }

    /**
     * Converte recursivamente um objeto stdClass para array
     */
    private function objectToArray($obj): array
    {
        if (is_object($obj)) {
            $obj = (array) $obj;
        }
        if (is_array($obj)) {
            $result = [];
            foreach ($obj as $key => $value) {
                if (is_object($value) || is_array($value)) {
                    $result[$key] = $this->objectToArray($value);
                } else {
                    $result[$key] = $value;
                }
            }
            return $result;
        }
        return [];
    }

    /**
     * Extrai o token do cabeçalho Authorization (Bearer ...)
     */
    public function extractTokenFromHeader(string $authorizationHeader): ?string
    {
        if (empty($authorizationHeader) || strpos($authorizationHeader, 'Bearer ') !== 0) {
            return null;
        }
        return substr($authorizationHeader, 7);
    }
}
