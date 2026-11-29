<?php

namespace App\Support;

use Generator;

/**
 * Lectura en streaming de un CSV: detecta el delimitador (coma, punto y coma, tabulación),
 * ignora el BOM de UTF-8 y las líneas vacías, y nunca carga el archivo completo en memoria.
 */
class CsvReader
{
    private const DELIMITERS = [',', ';', "\t"];

    public static function detectDelimiter(string $absolutePath): string
    {
        $handle = fopen($absolutePath, 'r');
        $line = $handle ? self::firstRecord($handle) : '';
        if ($handle) {
            fclose($handle);
        }
        $line = self::stripBom($line);

        $best = ',';
        $max = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $count = substr_count($line, $delimiter);
            if ($count > $max) {
                $max = $count;
                $best = $delimiter;
            }
        }

        return $best;
    }

    /**
     * Primer registro con datos, como lo leerá fgetcsv: salta las líneas vacías del principio
     * y sigue leyendo mientras un campo entre comillas traiga saltos de línea.
     *
     * @param  resource  $handle
     */
    private static function firstRecord($handle): string
    {
        $record = '';
        while (($line = fgets($handle)) !== false) {
            if ($record === '' && trim(self::stripBom($line)) === '') {
                continue;
            }
            $record .= $line;
            if (substr_count($record, '"') % 2 === 0) {
                break;
            }
        }

        return $record;
    }

    /**
     * @return Generator<int, list<string|null>>
     */
    public static function rows(string $absolutePath, string $delimiter = ','): Generator
    {
        $handle = fopen($absolutePath, 'r');
        if ($handle === false) {
            return;
        }

        try {
            $first = true;
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if ($row === [null]) {
                    continue; // línea vacía
                }
                if ($first) {
                    $row[0] = self::stripBom((string) $row[0]);
                    $first = false;
                }
                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Cuenta filas de datos (sin la cabecera) y el ancho máximo de columnas.
     *
     * @return array{rows: int, columns: int}
     */
    public static function summarize(string $absolutePath, string $delimiter = ','): array
    {
        $rows = 0;
        $columns = 0;
        foreach (self::rows($absolutePath, $delimiter) as $row) {
            $rows++;
            $columns = max($columns, count($row));
        }

        return ['rows' => max(0, $rows - 1), 'columns' => $columns];
    }

    /**
     * Cabecera y las primeras $limit filas de datos.
     *
     * @return array{header: list<string|null>, rows: list<list<string|null>>}
     */
    public static function preview(string $absolutePath, string $delimiter = ',', int $limit = 50): array
    {
        $header = [];
        $rows = [];
        $i = 0;
        foreach (self::rows($absolutePath, $delimiter) as $row) {
            if ($i++ === 0) {
                $header = $row;

                continue;
            }
            if (count($rows) >= $limit) {
                break;
            }
            $rows[] = $row;
        }

        return ['header' => $header, 'rows' => $rows];
    }

    private static function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }
}
