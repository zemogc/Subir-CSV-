<?php

namespace App\Support;

use Generator;

/**
 * Lectura en streaming de un CSV: detecta el delimitador (coma, punto y coma, tabulación),
 * ignora el BOM de UTF-8 y las líneas vacías, acepta finales de línea CRLF, LF y CR (Mac clásico),
 * y nunca carga el archivo completo en memoria.
 */
class CsvReader
{
    private const DELIMITERS = [',', ';', "\t"];

    /**
     * Prueba cada separador leyendo el primer registro con fgetcsv, igual que lo leerá rows()
     * (sin BOM, sin líneas vacías, con saltos de línea dentro de comillas): así unas comillas
     * solo encierran un campo cuando lo abren, y en `Pantalla 15";Precio` son texto en vez de
     * abrir un campo que llega hasta el final del archivo.
     *
     * Gana el separador con menos campos dudosos y, entre esos, el que da más campos. Un campo
     * es dudoso si conserva unas comillas junto a otro separador candidato: el separador probado
     * partió el registro por dentro de un campo entre comillas (`"Valor (COP, IVA)";Fecha`
     * leído con coma). Si ninguno da más de un campo, coma.
     */
    public static function detectDelimiter(string $absolutePath): string
    {
        $best = ',';
        $bestDoubtful = PHP_INT_MAX;
        $bestFields = 1;
        foreach (self::DELIMITERS as $delimiter) {
            $others = implode('', array_diff(self::DELIMITERS, [$delimiter]));
            foreach (self::rows($absolutePath, $delimiter) as $record) {
                $fields = count($record);
                $doubtful = count(array_filter($record, fn (?string $field) => str_contains((string) $field, '"')
                    && strpbrk((string) $field, $others) !== false));

                if ($fields > 1 && ($doubtful < $bestDoubtful || ($doubtful === $bestDoubtful && $fields > $bestFields))) {
                    $best = $delimiter;
                    $bestDoubtful = $doubtful;
                    $bestFields = $fields;
                }
                break;
            }
        }

        return $best;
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
                }
                if (trim(implode('', $row)) === '') {
                    continue; // fila sin datos (p. ej. ";;" que exporta Excel)
                }
                yield array_map(self::toUtf8(...), $row);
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
     * Cabecera y las primeras $limit filas de datos, con a lo sumo $maxColumns columnas.
     * `columns` es el ancho real de esas filas, para avisar cuando la vista previa se recorta.
     *
     * Sin el recorte, un CSV de 2 MB con una cabecera de cientos de miles de columnas (datos
     * "anchos", series en una fila) agotaba la memoria al rellenar 50 filas a ese ancho y la
     * vista previa daba un error 500.
     *
     * @return array{header: list<string|null>, rows: list<list<string|null>>, columns: int}
     */
    public static function preview(string $absolutePath, string $delimiter = ',', int $limit = 50, int $maxColumns = 100): array
    {
        $header = null;
        $rows = [];
        $columns = 0;
        foreach (self::rows($absolutePath, $delimiter) as $row) {
            if ($header !== null && count($rows) >= $limit) {
                break;
            }
            $columns = max($columns, count($row));
            $row = array_slice($row, 0, $maxColumns);
            if ($header === null) {
                $header = $row;
            } else {
                $rows[] = $row;
            }
        }

        // Filas con más o menos celdas que la cabecera: se rellenan para que la tabla quede cuadrada.
        $width = min($columns, $maxColumns);
        $header = array_pad($header ?? [], $width, '');
        $rows = array_map(fn (array $row) => array_pad($row, $width, ''), $rows);

        return ['header' => $header, 'rows' => $rows, 'columns' => $columns];
    }

    /** Excel en español guarda los CSV en Windows-1252 si no se elige "CSV UTF-8". */
    private static function toUtf8(?string $cell): ?string
    {
        return $cell === null || mb_check_encoding($cell, 'UTF-8')
            ? $cell
            : mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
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
