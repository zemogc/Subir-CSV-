<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Excel escribe y respeta una primera línea "sep=X" que declara el separador del CSV. */
class CsvConLineaSepTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    private function upload(string $content)
    {
        return $this->actingAs($this->user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent('datos.csv', $content),
        ]);
    }

    public function test_la_linea_sep_no_cuenta_como_cabecera_ni_como_fila(): void
    {
        $this->upload("sep=;\r\nNombre;Ciudad\r\nAna;Cali\r\nLuis;Pasto\r\n")
            ->assertSessionHas('success', 'Archivo subido: 2 filas y 2 columnas.');

        $upload = $this->user->uploads()->first();
        $this->assertSame(';', $upload->delimiter);

        $this->actingAs($this->user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertDontSee('sep=')
            ->assertSeeInOrder(['Nombre', 'Ciudad', 'Ana', 'Cali', 'Luis', 'Pasto']);
    }

    public function test_la_linea_sep_define_un_separador_que_no_se_detectaria(): void
    {
        // Con BOM y en mayúsculas, como la escriben algunos programas; "|" no está entre los detectados
        $this->upload("\xEF\xBB\xBFSEP=|\nCódigo|Producto\n7|Café\n")
            ->assertSessionHas('success', 'Archivo subido: 1 filas y 2 columnas.');

        $upload = $this->user->uploads()->first();
        $this->assertSame('|', $upload->delimiter);

        $this->actingAs($this->user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertSeeInOrder(['Código', 'Producto', '7', 'Café']);
    }

    public function test_un_archivo_con_solo_la_linea_sep_esta_vacio(): void
    {
        $this->upload("sep=,\n")->assertSessionHasErrors('csv_file');

        $this->assertSame(0, $this->user->uploads()->count());
    }

    public function test_un_texto_que_solo_empieza_por_sep_sigue_siendo_la_cabecera(): void
    {
        $this->upload("sep=;x\nNombre;Ciudad\n")->assertSessionHas('success', 'Archivo subido: 1 filas y 2 columnas.');
    }
}
