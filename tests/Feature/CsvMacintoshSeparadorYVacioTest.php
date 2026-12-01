<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvMacintoshSeparadorYVacioTest extends TestCase
{
    use RefreshDatabase;

    private function subir(User $user, string $content, string $name = 'datos.csv'): ?Upload
    {
        $this->actingAs($user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);

        return $user->uploads()->latest('id')->first();
    }

    /** Archivo real en disco (no UploadedFile::fake): el tipo MIME sale del contenido, como en producción. */
    private function archivoReal(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** "CSV (Macintosh)" de Excel: fin de línea CR y codificación Mac Roman (á = 0x87, í = 0x92, ñ = 0x96). */
    public function test_excel_csv_macintosh_shows_accented_characters(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $upload = $this->subir($user, "ciudad;departamento\rBogot\x87;Cundinamarca\rMedell\x92n;Antioquia\rCa\x96asgordas;Antioquia\r");

        $this->assertSame(3, $upload->rows);
        $this->actingAs($user)->get(route('upload.show', $upload))
            ->assertOk()
            ->assertSee('Bogotá')
            ->assertSee('Medellín')
            ->assertSee('Cañasgordas')
            ->assertDontSee('Bogot‡');
    }

    /** Un Windows-1252 con CRLF (Excel en Windows) sigue leyéndose como Windows-1252. */
    public function test_windows_1252_with_crlf_is_still_read_as_windows_1252(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "ciudad;departamento\r\nBogot\xE1;Cundinamarca\r\nMedell\xEDn;Antioquia\r\n");

        $this->assertSame([['Bogotá', 'Cundinamarca'], ['Medellín', 'Antioquia']], CsvReader::preview($path, ';')['rows']);
    }

    /** La línea "sep=;" que Excel entiende al abrir un CSV fija el separador y no es la cabecera. */
    public function test_excel_separator_hint_line_is_not_the_header(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $upload = $this->subir($user, "\xEF\xBB\xBFsep=;\r\nnombre;edad\r\nAna;30\r\nLuis;41\r\n");

        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(2, $upload->rows);
        $this->assertSame(2, $upload->columns);
        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path), $upload->delimiter);
        $this->assertSame(['nombre', 'edad'], $preview['header']);
        $this->assertSame([['Ana', '30'], ['Luis', '41']], $preview['rows']);
    }

    /** La línea "sep=" se reconoce en mayúsculas y aunque la cabecera tenga más comas que punto y coma. */
    public function test_separator_hint_in_uppercase_is_honored_and_skipped(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "SEP=;\nprecio (COP, IVA), descuento;total\n1,50;2\n");

        $this->assertSame(';', CsvReader::detectDelimiter($path));
        $this->assertSame(['rows' => 1, 'columns' => 2], CsvReader::summarize($path, ';'));
    }

    /**
     * Un archivo de 0 bytes es un CSV vacío, no "un archivo que no es CSV o TXT": su tipo MIME
     * (application/x-empty) no tiene extensión y la regla mimes fallaba antes de mirar el contenido.
     */
    public function test_zero_byte_file_is_reported_as_empty(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/upload', ['csv_file' => $this->archivoReal('vacio.csv', '')])
            ->assertSessionHasErrors(['csv_file' => 'El archivo está vacío o no es un CSV válido.']);

        $this->assertSame(0, Upload::count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
}
