<?php

namespace App\Support;

use php_user_filter;

/**
 * Filtro de lectura que convierte cada CR suelto (fin de línea de Mac clásico, "CSV (Macintosh)"
 * de Excel) en LF, para que fgets y fgetcsv vean las líneas. Los CRLF no se tocan.
 *
 * Trabaja por bloques: un CR al final de un bloque se guarda hasta ver el siguiente byte,
 * así un CRLF partido entre dos bloques no se convierte en dos saltos de línea.
 */
class LoneCarriageReturnFilter extends php_user_filter
{
    public const NAME = 'csvreader.lone_cr';

    private string $pending = '';

    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $data = $this->pending;
        $this->pending = '';
        while ($bucket = stream_bucket_make_writeable($in)) {
            $data .= $bucket->data;
            $consumed += $bucket->datalen;
        }

        if (! $closing && str_ends_with($data, "\r")) {
            $this->pending = "\r";
            $data = substr($data, 0, -1);
        }

        if ($data === '') {
            return $closing ? PSFS_PASS_ON : PSFS_FEED_ME;
        }

        stream_bucket_append($out, stream_bucket_new($this->stream, preg_replace('/\r(?!\n)/', "\n", $data)));

        return PSFS_PASS_ON;
    }

    /**
     * @param  resource  $handle
     */
    public static function attach($handle): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
        stream_filter_append($handle, self::NAME, STREAM_FILTER_READ);
    }
}
