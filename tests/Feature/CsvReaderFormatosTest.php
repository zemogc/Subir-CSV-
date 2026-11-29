<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvReaderFormatosTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, string $name, string $content)
    {
        return $this->actingAs($user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    /** Un separador dentro de un encabezado entre comillas no cuenta al detectar el delimitador. */
    public function test_semicolon_csv_with_commas_inside_quoted_header_is_detected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->upload($user, 'ventas.csv',
            "\"Cliente (apellido, nombre)\";\"Valor (COP, IVA incluido)\"\n\"Pérez, Ana\";\"1.234,56\"\n\"Gómez, Luis\";\"2.000,00\"\n"
        )->assertSessionHas('success');

        $upload = $user->uploads()->first();
        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(2, $upload->columns);

        $this->actingAs($user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertSee('Cliente (apellido, nombre)')
            ->assertSee('1.234,56');
    }

    /** Un CSV en Windows-1252 (Excel "CSV delimitado por comas" en es-CO) se ve con tildes en la vista previa. */
    public function test_latin1_csv_preview_shows_accented_characters(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->upload($user, 'ciudades.csv', "id;ciudad\n1;Bogot\xE1\n2;Medell\xEDn\n3;Ibagu\xE9\n")
            ->assertSessionHas('success');

        $upload = $user->uploads()->first();
        $this->actingAs($user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertSee('Bogotá')
            ->assertSee('Medellín')
            ->assertDontSee("\u{FFFD}");
    }

    /** Las filas solo con celdas vacías (las ";;" de Excel) no cuentan como datos. */
    public function test_rows_with_only_empty_cells_are_not_counted(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->upload($user, 'excel.csv', "nombre;edad;ciudad\r\nAna;30;Cali\r\n;;\r\n;;\r\n;;\r\n")
            ->assertSessionHas('success', 'Archivo subido: 1 filas y 3 columnas.');
        $this->assertSame(1, $user->uploads()->first()->rows);
    }

    /** Un CSV UTF-8 vacío de Excel (solo el BOM) se rechaza como archivo vacío. */
    public function test_bom_only_file_is_rejected_as_empty(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->upload($user, 'vacio.csv', "\xEF\xBB\xBF\r\n")
            ->assertSessionHasErrors('csv_file');
        $this->assertSame(0, $user->uploads()->count());
        $this->assertCount(0, Storage::disk('local')->files('uploads'));
    }
}
