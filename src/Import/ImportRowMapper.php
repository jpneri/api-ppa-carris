<?php

declare(strict_types=1);

namespace PpaCarris\Api\Import;

/**
 * Mapeia uma linha CSV (com índice de cabeçalho) para o array de dados para INSERT em estabelecimentos.
 */
class ImportRowMapper
{
    private CsvHeaderMapper $headerMapper;
    private MunicipioCategoriaLookup $lookup;

    public function __construct(CsvHeaderMapper $headerMapper, MunicipioCategoriaLookup $lookup)
    {
        $this->headerMapper = $headerMapper;
        $this->lookup = $lookup;
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int>      $headerIndex
     * @return array<string, mixed>|null Dados para INSERT, ou null se nome vazio
     */
    public function mapRowToLocal(array $row, array $headerIndex): ?array
    {
        $nome = $this->headerMapper->getVal($row, $headerIndex, 'Nome');
        if ($nome === '') {
            return null;
        }

        $municipioNome = $this->headerMapper->getVal($row, $headerIndex, 'Município');
        $categoriaNome = $this->headerMapper->getVal($row, $headerIndex, 'Categoria');
        $lat = $this->headerMapper->getVal($row, $headerIndex, 'Latitude');
        $lon = $this->headerMapper->getVal($row, $headerIndex, 'Longitude');
        return [
            'nome' => $nome,
            'morada' => $this->headerMapper->getVal($row, $headerIndex, 'Morada') ?: null,
            'municipio_id' => $this->lookup->getMunicipioId($municipioNome),
            'categoria_id' => $this->lookup->getCategoriaId($categoriaNome),
            'latitude' => $lat !== '' ? $lat : null,
            'longitude' => $lon !== '' ? $lon : null,
            'telefone' => $this->headerMapper->truncate($this->headerMapper->getVal($row, $headerIndex, 'Telefone'), 20) ?: null,
            'email' => $this->headerMapper->getVal($row, $headerIndex, 'E-mail') ?: null,
            'reservas_app' => $this->headerMapper->getVal($row, $headerIndex, 'Reservas pela app') ?: null,
            'horario_segunda' => $this->headerMapper->getVal($row, $headerIndex, 'Segunda-Feira') ?: null,
            'horario_terca' => $this->headerMapper->getVal($row, $headerIndex, 'Terça-Feira') ?: null,
            'horario_quarta' => $this->headerMapper->getVal($row, $headerIndex, 'Quarta-Feira') ?: null,
            'horario_quinta' => $this->headerMapper->getVal($row, $headerIndex, 'Quinta-Feira') ?: null,
            'horario_sexta' => $this->headerMapper->getVal($row, $headerIndex, 'Sexta-Feira') ?: null,
            'horario_sabado' => $this->headerMapper->getVal($row, $headerIndex, 'Sábado') ?: null,
            'horario_domingo' => $this->headerMapper->getVal($row, $headerIndex, 'Domingo') ?: null,
            'horario_feriados' => $this->headerMapper->getVal($row, $headerIndex, 'Feriados') ?: null,
            'foto_url' => $this->headerMapper->getVal($row, $headerIndex, 'Foto Principal') ?: null,
            'fotos_interior' => $this->headerMapper->getVal($row, $headerIndex, 'Fotos Interior') ?: null,
            'fotos_exterior' => $this->headerMapper->getVal($row, $headerIndex, 'Fotos Exterior') ?: null,
            'fotos_cardapio' => $this->headerMapper->getVal($row, $headerIndex, 'Fotos Cardápio (Menu)', 'Fotos Cardápio') ?: null,
            'fotos_pratos_bebidas' => $this->headerMapper->getVal($row, $headerIndex, 'Fotos de Pratos/Bebidas') ?: null,
            'fotos_clientes' => $this->headerMapper->getVal($row, $headerIndex, 'Fotos de Clientes') ?: null,
            'acessibilidade' => $this->headerMapper->getVal($row, $headerIndex, 'Acessibilidade') ?: null,
            'opcoes_servico' => $this->headerMapper->getVal($row, $headerIndex, 'Opções de serviço') ?: null,
            'pagamentos' => $this->headerMapper->getVal($row, $headerIndex, 'Pagamentos') ?: null,
            'estacionamento' => $this->headerMapper->getVal($row, $headerIndex, 'Estacionamento') ?: null,
            'comodidades' => $this->headerMapper->getVal($row, $headerIndex, 'Comodidades') ?: null,
            'animais_estimacao' => $this->headerMapper->getVal($row, $headerIndex, 'Animais de Estimação') ?: null,
            'opcoes_menu' => $this->headerMapper->getVal($row, $headerIndex, 'Opções de Menu') ?: null,
            'publico_alvo' => $this->headerMapper->getVal($row, $headerIndex, 'Bom Para (Públicos)', 'Bom Para') ?: null,
        ];
    }
}
