<?php

declare(strict_types=1);

namespace PpaCarris\Api\Import;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Resolve ID de município e categoria por nome (normalizado). Usado na importação CSV.
 */
class MunicipioCategoriaLookup
{
    private Connection $db;

    /** @var array<string, int> nome do município (normalizado) => id */
    private array $municipiosByIdentifier = [];

    /** @var array<string, int> nome da categoria (normalizado) => id */
    private array $categoriasByIdentifier = [];

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->loadLookups();
    }

    private function loadLookups(): void
    {
        $mun = $this->db->fetchAllAssociative('SELECT id, nome FROM municipios');
        foreach ($mun as $row) {
            $this->municipiosByIdentifier[$this->normalize($row['nome'])] = (int) $row['id'];
        }

        $cat = $this->db->fetchAllAssociative("SELECT id, nome, slug FROM categorias WHERE tipo = 'estabelecimento'");
        foreach ($cat as $row) {
            $n = $this->normalize($row['nome']);
            $this->categoriasByIdentifier[$n] = (int) $row['id'];
            if (isset($row['slug']) && $row['slug'] !== '') {
                $this->categoriasByIdentifier[$this->normalize($row['slug'])] = (int) $row['id'];
            }
        }
    }

    public function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = preg_replace('/\s+/u', ' ', $s);
        return $s;
    }

    public function getMunicipioId(string $nome): ?int
    {
        if ($nome === '') {
            return null;
        }
        return $this->municipiosByIdentifier[$this->normalize($nome)] ?? null;
    }

    public function getCategoriaId(string $nome): ?int
    {
        if ($nome === '') {
            return null;
        }
        return $this->categoriasByIdentifier[$this->normalize($nome)] ?? null;
    }
}
