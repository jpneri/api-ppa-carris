<?php

declare(strict_types=1);

namespace PpaCarris\Api\User;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;
use PpaCarris\Api\Onboarding\UserPreferencesRepository;

class UserService
{
    private Connection $db;
    private UserPreferencesRepository $preferences;

    public function __construct(?UserPreferencesRepository $preferences = null)
    {
        $this->db = Database::getConnection();
        $this->preferences = $preferences ?? new UserPreferencesRepository();
    }

    /**
     * Cria um novo utilizador (nome, email).
     *
     * @return array{id: int, nome: string|null, email: string, created_at: string}
     * @throws \Exception
     */
    public function createUser(string $nome, string $email): array
    {
        $email = trim($email);
        $nome = trim($nome);

        if ($email === '') {
            throw new \Exception('E-mail é obrigatório', 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('E-mail inválido', 400);
        }

        $existente = $this->db->fetchAssociative(
            'SELECT id FROM usuarios WHERE email = ?',
            [$email]
        );

        if ($existente) {
            throw new \Exception('Já existe um utilizador com este e-mail', 409);
        }

        $this->db->insert('usuarios', [
            'nome' => $nome !== '' ? $nome : null,
            'email' => $email,
            'ativo' => 1,
        ]);

        $id = $this->db->lastInsertId();
        if ($id === false || $id === '0' || $id === 0) {
            throw new \RuntimeException('Não foi possível obter o ID do utilizador criado. Verifique a tabela usuarios (AUTO_INCREMENT).', 500);
        }
        $id = (int) $id;

        $this->preferences->ensureUserPreferences($id);

        $row = $this->db->fetchAssociative(
            'SELECT id, nome, email, created_at FROM usuarios WHERE id = ?',
            [$id]
        );
        if ($row === false) {
            throw new \RuntimeException('Utilizador criado mas não foi possível recuperar os dados.', 500);
        }

        return [
            'id' => (int) $row['id'],
            'nome' => $row['nome'],
            'email' => $row['email'],
            'created_at' => $row['created_at'],
        ];
    }
}
