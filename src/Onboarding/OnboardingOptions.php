<?php

declare(strict_types=1);

namespace PpaCarris\Api\Onboarding;

use Doctrine\DBAL\Connection;
use PpaCarris\Api\Config\Database;

/**
 * Opções de setup do onboarding: municípios e frequências de uso.
 */
class OnboardingOptions
{
    private Connection $db;

    /** Opções de frequência de uso (id enviado no payload, label para exibição) */
    private const FREQUENCIAS = [
        ['id' => 'Option A', 'label' => 'Option A'],
        ['id' => 'Option B', 'label' => 'Option B'],
        ['id' => 'Option C', 'label' => 'Option C'],
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Lista todos os municípios para as opções de onboarding.
     *
     * @return list<array{id: int, nome: string}>
     */
    public function getMunicipios(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, nome FROM municipios ORDER BY nome ASC'
        );

        return array_map(
            fn (array $row) => ['id' => (int) $row['id'], 'nome' => $row['nome']],
            $rows
        );
    }

    /**
     * Opções de frequência de uso (id + label).
     *
     * @return list<array{id: string, label: string}>
     */
    public function getFrequencias(): array
    {
        return self::FREQUENCIAS;
    }

    /**
     * Retorna municípios e frequências para GET /onboarding/options.
     */
    public function getSetupOptions(): array
    {
        return [
            'municipios' => $this->getMunicipios(),
            'frequencias' => $this->getFrequencias(),
        ];
    }
}
