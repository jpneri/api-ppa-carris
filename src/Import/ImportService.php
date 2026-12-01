<?php

declare(strict_types=1);

namespace PpaCarris\Api\Import;

/**
 * Importa estabelecimentos a partir do CSV "CAMPOS APP - PPA - Estabelecimentos".
 * Orquestra MunicipioCategoriaLookup, CsvHeaderMapper, ImportRowMapper e EstabelecimentosInserter.
 */
class ImportService
{
    private CsvHeaderMapper $headerMapper;
    private ImportRowMapper $rowMapper;
    private EstabelecimentosInserter $inserter;

    public function __construct(
        ?CsvHeaderMapper $headerMapper = null,
        ?ImportRowMapper $rowMapper = null,
        ?EstabelecimentosInserter $inserter = null
    ) {
        $lookup = new MunicipioCategoriaLookup();
        $this->headerMapper = $headerMapper ?? new CsvHeaderMapper();
        $this->rowMapper = $rowMapper ?? new ImportRowMapper($this->headerMapper, $lookup);
        $this->inserter = $inserter ?? new EstabelecimentosInserter();
    }

    /**
     * Importa a partir de um stream (ficheiro CSV).
     * A primeira linha pode ser título; a segunda é o cabeçalho; os dados começam na terceira.
     *
     * @param resource $stream
     * @return array{imported: int, errors: list<array{line: int, message: string}>}
     */
    public function importFromStream($stream): array
    {
        $imported = 0;
        $errors = [];
        $lineNum = 0;
        $headerIndex = null;

        while (($row = fgetcsv($stream, 0, ',', '"')) !== false) {
            $lineNum++;
            if ($row === [null] || (count($row) === 1 && trim($row[0] ?? '') === '')) {
                continue;
            }

            if ($lineNum === 1 && $this->headerMapper->looksLikeTitleRow($row)) {
                continue;
            }
            if ($lineNum === 1 || $headerIndex === null) {
                $headerIndex = $this->headerMapper->buildHeaderIndex($row);
                continue;
            }

            $data = $this->rowMapper->mapRowToLocal($row, $headerIndex);
            if ($data === null) {
                $errors[] = ['line' => $lineNum, 'message' => 'Nome do estabelecimento em falta'];
                continue;
            }

            try {
                $this->inserter->insert($data);
                $imported++;
            } catch (\Throwable $e) {
                $errors[] = ['line' => $lineNum, 'message' => $e->getMessage()];
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }
}
