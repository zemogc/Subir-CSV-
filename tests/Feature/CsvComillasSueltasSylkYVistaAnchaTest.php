<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvComillasSueltasSylkYVistaAnchaTest extends TestCase
{
    use RefreshDatabase;

    private function subir(User $user, UploadedFile $file): ?Upload
    {
        $this->actingAs($user)->post('/upload', ['csv_file' => $file]);

        return $user->uploads()->latest('id')->first();
    }

    /**
     * Archivo real en disco (no UploadedFile::fake): el tipo MIME sale del contenido, como en
     * producción, y no de la extensión del nombre.
     */
    private function archivoReal(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** Pulgadas en la cabecera: unas comillas en medio de un campo son texto para fgetcsv. */
    public function test_quote_inside_a_header_field_does_not_hide_the_semicolon_delimiter(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $upload = $this->subir($user, UploadedFile::fake()->createWithContent('televisores.csv',
            "Pantalla 15\";Referencia;Precio\nLED;TV-15;899,90\nOLED;TV-15X;1.299,00\n"
        ));

        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(3, $upload->columns);
        $this->assertSame(2, $upload->rows);

        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path), $upload->delimiter);
        $this->assertSame(['Pantalla 15"', 'Referencia', 'Precio'], $preview['header']);
        $this->assertSame(['LED', 'TV-15', '899,90'], $preview['rows'][0]);
    }

    /** Un campo entre comillas con el otro separador dentro no cambia el separador. */
    public function test_quoted_fields_with_the_other_delimiter_inside_keep_the_delimiter(): void
    {
        $detect = function (string $content): string {
            $path = tempnam(sys_get_temp_dir(), 'csv');
            file_put_contents($path, $content);

            return CsvReader::detectDelimiter($path);
        };

        $this->assertSame(',', $detect("id,\"Valor; IVA\",Fecha\n1,2,3\n"));
        // Comillas escapadas como las escribe Excel: "Pantalla 15""" es el texto Pantalla 15".
        $this->assertSame(';', $detect("\"Pantalla 15\"\"\";Referencia;Precio, COP\n1;2;3\n"));
        $this->assertSame("\t", $detect("Tubo 3/4\"\tCantidad\tPrecio, COP\n1\t2\t3\n"));
        $this->assertSame(',', $detect("nombre\nAna\n"));
    }

    /**
     * Con unas comillas sueltas en la cabecera, la detección leía hasta el final del archivo
     * recontando las comillas de todo lo leído en cada línea: tiempo cuadrático, y un CSV de
     * menos de 2 MB pasaba del límite de ejecución de PHP (error 500) al subirlo.
     */
    public function test_a_stray_quote_in_the_header_does_not_make_detection_quadratic(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "Tubo 1/2\";Cantidad\n".str_repeat("1;2\n", 400_000));

        $start = microtime(true);
        $delimiter = CsvReader::detectDelimiter($path);
        $elapsed = microtime(true) - $start;

        $this->assertLessThan(5, $elapsed, "La detección tardó {$elapsed} s.");
        $this->assertSame(';', $delimiter);
    }

    /** "ID;Producto" es un SYLK para libmagic: el CSV se rechazaba con "debe ser un CSV o TXT". */
    public function test_semicolon_csv_starting_with_id_p_is_not_rejected_as_sylk(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        foreach (['ID;Producto;Precio', 'ID;PEDIDO;CLIENTE', 'ID;Paciente;Edad'] as $header) {
            $this->actingAs($user)
                ->post('/upload', ['csv_file' => $this->archivoReal('datos.csv', "{$header}\n1;Café;3\n2;Pan;1\n")])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }

        $this->assertSame(3, Upload::count());
        $upload = $user->uploads()->latest('id')->first();
        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(3, $upload->columns);
        $this->assertSame(2, $upload->rows);

        // Un binario sigue sin pasar la validación.
        $this->actingAs($user)
            ->post('/upload', ['csv_file' => $this->archivoReal('datos.csv', "\x89PNG\r\n\x1a\n".str_repeat("\0", 64))])
            ->assertSessionHasErrors('csv_file');
        $this->assertSame(3, Upload::count());
    }

    /**
     * Datos "anchos": la cabecera tiene cientos de miles de columnas y las filas una sola.
     * Rellenar 50 filas a ese ancho agotaba la memoria y la vista previa daba un error 500.
     */
    public function test_preview_of_a_very_wide_csv_is_limited_to_the_first_columns(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $columns = 300_000;
        $content = implode(',', array_map(fn ($i) => $i <= 200 ? "c{$i}" : 'x', range(1, $columns)))."\n".str_repeat("1\n", 60);
        $this->assertLessThan(2048 * 1024, strlen($content));

        $upload = $this->subir($user, UploadedFile::fake()->createWithContent('serie.csv', $content));
        $this->assertSame($columns, $upload->columns);

        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path), $upload->delimiter);
        $this->assertCount(100, $preview['header']);
        $this->assertSame('c100', $preview['header'][99]);
        $this->assertSame($columns, $preview['columns']);
        $this->assertCount(50, $preview['rows']);
        $this->assertSame(array_pad(['1'], 100, ''), $preview['rows'][0]);

        $this->actingAs($user)->get(route('upload.show', $upload))
            ->assertOk()
            ->assertSee('c100')
            ->assertDontSee('c101</th>', false)
            ->assertSee('Se muestran las primeras 100 de 300,000 columnas.');
    }

    public function test_preview_of_a_normal_csv_does_not_mention_hidden_columns(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $upload = $this->subir($user, UploadedFile::fake()->createWithContent('datos.csv', "a,b\n1,2\n"));

        $this->actingAs($user)->get(route('upload.show', $upload))
            ->assertOk()
            ->assertDontSee('Se muestran las primeras');
    }
}
