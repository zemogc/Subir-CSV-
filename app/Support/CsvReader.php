<?php

namespace App\Support;

use Generator;

/**
 * Lectura en streaming de un CSV: detecta el delimitador (coma, punto y coma, tabulación),
 * ignora el BOM de UTF-8, las líneas vacías y la línea "sep=" de Excel, acepta finales de línea
 * CRLF, LF y CR (Mac clásico), y nunca carga el archivo completo en memoria.
 */
class CsvReader
{
    private const DELIMITERS = [',', ';', "\t"];

    public static function detectDelimiter(string $absolutePath): string
    {
        $handle = self::open($absolutePath);
        $line = $handle ? self::firstRecord($handle) : '';
        if ($handle) {
            fclose($handle);
        }
        $line = self::stripBom($line);

        // Excel toma una primera línea "sep=;" como el separador del archivo y no la muestra.
        if (preg_match('/^sep=([^"\r\n])\r?\n?$/i', $line, $hint)) {
            return $hint[1];
        }

        // Las comillas alternan dentro/fuera ("" escapado alterna dos veces): solo se cuentan
        // los separadores que quedan fuera de un campo entre comillas.
        $outside = implode('', array_filter(explode('"', $line), fn ($k) => $k % 2 === 0, ARRAY_FILTER_USE_KEY));

        $best = ',';
        $max = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $count = substr_count($outside, $delimiter);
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
        while (($line = @fgets($handle)) !== false) {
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
        $handle = self::open($absolutePath);
        if ($handle === false) {
            return;
        }

        $legacy = self::legacyEncoding($absolutePath);

        try {
            $first = true;
            // @: un UTF-16 dañado hace que el filtro iconv avise y corte la lectura ahí.
            while (($row = @fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                if ($row === [null]) {
                    continue; // línea vacía
                }
                if ($first) {
                    $row[0] = self::stripBom((string) $row[0]);
                    $first = false;
                    if (count($row) === 2 && strcasecmp($row[0], 'sep=') === 0 && $row[1] === '') {
                        continue; // línea "sep=;" de Excel: no es la cabecera
                    }
                }
                if (trim(implode('', $row)) === '') {
                    continue; // fila sin datos (p. ej. ";;" que exporta Excel)
                }
                yield array_map(fn (?string $cell) => self::toUtf8($cell, $legacy), $row);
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

        // Filas con más o menos celdas que la cabecera: se rellenan para que la tabla quede cuadrada.
        $width = max([count($header), ...array_map(count(...), $rows)]);
        $header = array_pad($header, $width, '');
        $rows = array_map(fn (array $row) => array_pad($row, $width, ''), $rows);

        return ['header' => $header, 'rows' => $rows];
    }

    /**
     * Excel en español guarda los CSV en Windows-1252 si no se elige "CSV UTF-8"; el "CSV
     * (Macintosh)" de Excel para Mac, en Mac Roman (ver legacyEncoding()).
     */
    private static function toUtf8(?string $cell, string $legacy = 'Windows-1252'): ?string
    {
        if ($cell === null || mb_check_encoding($cell, 'UTF-8')) {
            return $cell;
        }
        // mbstring no trae Mac Roman; @: el iconv de musl (Alpine) tampoco, y entonces Windows-1252.
        $converted = $legacy === 'MACINTOSH' ? @iconv('MACINTOSH', 'UTF-8', $cell) : false;

        return $converted !== false ? $converted : mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
    }

    /**
     * Codificación de las celdas que no son UTF-8. El "CSV (Macintosh)" de Excel es el único que
     * termina las líneas solo con CR, y viene en Mac Roman: leído como Windows-1252, "Bogotá"
     * se veía "Bogot‡" y "Cañasgordas", "Ca–asgordas".
     */
    private static function legacyEncoding(string $absolutePath): string
    {
        $start = (string) @file_get_contents($absolutePath, false, null, 0, 8192);

        return str_contains($start, "\r") && ! str_contains($start, "\n") ? 'MACINTOSH' : 'Windows-1252';
    }

    private static function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    /**
     * Abre el CSV y deja el flujo en UTF-8 sin BOM. El BOM se quita antes de fgetcsv: si no,
     * las comillas del primer campo (`"Apellido, Nombre"`, como exporta PowerShell) no están
     * al inicio del campo y se leen como texto. Excel guarda "Texto Unicode" en UTF-16 con BOM:
     * se convierte al leer (un UTF-16 dañado termina donde está el error, ver rows()).
     *
     * @return resource|false
     */
    private static function open(string $absolutePath)
    {
        $handle = fopen($absolutePath, 'r');
        if ($handle === false) {
            return false;
        }

        $start = (string) fread($handle, 3);
        $utf16 = match (substr($start, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };
        if ($utf16 !== null) {
            fseek($handle, 2);
            stream_filter_append($handle, "convert.iconv.{$utf16}/UTF-8", STREAM_FILTER_READ);
        } elseif ($start !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        LoneCarriageReturnFilter::attach($handle);

        return $handle;
    }
}
