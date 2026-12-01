<?php

declare(strict_types=1);

namespace PpaCarris\Api\Import;

/**
 * Interpreta cabeçalho CSV e extrai valores de linha por nome de coluna (com normalização).
 */
class CsvHeaderMapper
{
    public function looksLikeTitleRow(array $row): bool
    {
        $first = trim($row[0] ?? '');
        return $first !== '' && (stripos($first, 'Dados') !== false || stripos($first, 'CAMPOS') !== false);
    }

    /**
     * Constrói mapa nome normalizado do cabeçalho => índice da coluna.
     *
     * @return array<string, int>
     */
    public function buildHeaderIndex(array $row): array
    {
        $index = [];
        foreach ($row as $i => $cell) {
            $name = $this->normalizeHeader(trim($cell ?? ''));
            if ($name !== '') {
                $index[$name] = $i;
            }
        }
        return $index;
    }

    public function normalizeHeader(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = preg_replace('/\s+/u', ' ', $s);
        $s = preg_replace('/[^\p{L}\p{N}\s\-]/u', '', $s);
        return trim($s);
    }

    public function getColumnIndex(array $headerIndex, string ...$possibleKeys): ?int
    {
        foreach ($possibleKeys as $key) {
            $normalized = $this->normalizeHeader($key);
            if (isset($headerIndex[$normalized])) {
                return $headerIndex[$normalized];
            }
            foreach ($headerIndex as $h => $i) {
                if ($this->normalizeForMatch($h) === $this->normalizeForMatch($normalized)) {
                    return $i;
                }
            }
        }
        return null;
    }

    public function normalizeForMatch(string $s): string
    {
        $s = \Normalizer::normalize($s, \Normalizer::FORM_D);
        $s = preg_replace('/\p{Mn}/u', '', $s);
        $s = preg_replace('/[\s\-_\(\)]/u', '', $s);
        return mb_strtolower($s, 'UTF-8');
    }

    public function getVal(array $row, array $headerIndex, string ...$keys): string
    {
        $i = $this->getColumnIndex($headerIndex, ...$keys);
        if ($i === null || !isset($row[$i])) {
            return '';
        }
        return trim((string) $row[$i]);
    }

    public function truncate(string $s, int $maxLen): string
    {
        if (mb_strlen($s, 'UTF-8') <= $maxLen) {
            return $s;
        }
        return mb_substr($s, 0, $maxLen, 'UTF-8');
    }
}
