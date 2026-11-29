<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvFinesDeLineaYLimitesTest extends TestCase
{
    use RefreshDatabase;

    private function subir(User $user, string $content, string $name = 'datos.csv'): ?Upload
    {
        $this->actingAs($user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);

        return $user->uploads()->latest('id')->first();
    }

    private function archivo(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return $path;
    }

    public function test_mac_classic_file_with_cr_only_line_endings_is_read_row_by_row(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        // Excel 2011 para Mac y otros programas antiguos guardan "CSV (Macintosh)" con solo CR.
        $upload = $this->subir($user, "nombre;edad\rAna;30\rLuis;41\r");

        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(2, $upload->rows);
        $this->assertSame(2, $upload->columns);

        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path), ';');
        $this->assertSame(['nombre', 'edad'], $preview['header']);
        $this->assertSame([['Ana', '30'], ['Luis', '41']], $preview['rows']);
    }

    public function test_mixed_crlf_lf_and_cr_line_endings(): void
    {
        $path = $this->archivo("nombre,edad\r\nAna,30\rLuis,41\nEva,25\r\n\"Notas\r\ncon salto\",1");

        $this->assertSame(['rows' => 4, 'columns' => 2], CsvReader::summarize($path));
        $rows = iterator_to_array(CsvReader::rows($path), false);
        $this->assertSame(['Luis', '41'], $rows[2]);
        // Un CRLF dentro de un campo entre comillas se conserva tal cual.
        $this->assertSame("Notas\r\ncon salto", $rows[4][0]);
    }

    public function test_delimiter_is_detected_on_the_first_record_of_a_cr_only_file(): void
    {
        // Con solo CR, fgets devolvía el archivo entero: las comas decimales de los datos
        // superaban a los punto y coma y el separador quedaba en coma.
        $path = $this->archivo("precio;iva\r1,50;0,19\r2,25;0,19\r3,75;0,19\r");

        $this->assertSame(';', CsvReader::detectDelimiter($path));
    }

    public function test_line_endings_split_across_read_chunks_are_kept(): void
    {
        // El CRLF del campo entre comillas cae justo en el borde de un bloque de lectura (8192 bytes).
        $head = "h\r\n\"";
        $cell = str_repeat('a', 8191 - strlen($head))."\r\nb";
        $path = $this->archivo($head.$cell."\"\r".str_repeat("1\r", 5000));

        $rows = iterator_to_array(CsvReader::rows($path), false);

        $this->assertSame($cell, $rows[1][0]);
        $this->assertCount(5002, $rows);
    }

    public function test_file_over_the_server_upload_limit_gets_a_message_with_the_limit(): void
    {
        $user = User::factory()->create();
        $path = $this->archivo("a,b\n1,2\n");
        // Lo que recibe Laravel cuando el archivo supera upload_max_filesize de PHP.
        $tooBig = new UploadedFile($path, 'grande.csv', 'text/csv', UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs($user)->post('/upload', ['csv_file' => $tooBig])
            ->assertSessionHasErrors(['csv_file' => 'El archivo no se pudo subir: el tamaño máximo es 2 MB.']);
    }

    public function test_validation_messages_of_the_upload_form_are_in_spanish(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/upload', [])
            ->assertSessionHasErrors(['csv_file' => 'Selecciona un archivo CSV.']);
        $this->actingAs($user)->post('/upload', ['csv_file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')])
            ->assertSessionHasErrors(['csv_file' => 'El archivo debe ser un CSV o TXT.']);
        $this->actingAs($user)->post('/upload', ['csv_file' => UploadedFile::fake()->create('grande.csv', 3000, 'text/csv')])
            ->assertSessionHasErrors(['csv_file' => 'El archivo supera el tamaño máximo de 2 MB.']);
    }

    public function test_preview_rows_with_more_or_fewer_cells_than_the_header_are_padded(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $upload = $this->subir($user, "a,b,c\n1\n1,2,3,4\n");

        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path));
        $this->assertSame(['a', 'b', 'c', ''], $preview['header']);
        $this->assertSame([['1', '', '', ''], ['1', '2', '3', '4']], $preview['rows']);

        // La tabla queda cuadrada: 4 celdas de cabecera y 4 por fila.
        $html = $this->actingAs($user)->get(route('upload.show', $upload))->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, '<th '));
        $this->assertSame(8, substr_count($html, '<td '));
    }
}
