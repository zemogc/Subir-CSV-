<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvBomUtf16YCamposEnArregloTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(User $user, string $name, string $content)
    {
        return $this->actingAs($user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    /**
     * UTF-8 con BOM y todos los campos entre comillas (PowerShell Export-Csv, muchos ERP):
     * la coma dentro del primer encabezado no parte la columna ni deja comillas en el texto.
     */
    public function test_bom_followed_by_a_quoted_first_field_keeps_the_header_intact(): void
    {
        $user = User::factory()->create();

        $this->upload($user, 'clientes.csv',
            "\xEF\xBB\xBF\"Apellido, Nombre\",\"Edad\"\r\n\"Pérez, Ana\",\"30\"\r\n\"Gómez, Luis\",\"41\"\r\n"
        )->assertSessionHas('success', 'Archivo subido: 2 filas y 2 columnas.');

        $upload = $user->uploads()->first();
        $this->assertSame(',', $upload->delimiter);
        $this->assertSame(2, $upload->columns);

        $this->actingAs($user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertSeeInOrder(['<th', 'Apellido, Nombre', '</th>', '<th', 'Edad', '</th>'], false)
            ->assertDontSee('&quot;Apellido', false);
    }

    /**
     * Excel "Texto Unicode (*.txt)" guarda UTF-16LE con BOM y tabulaciones; el formulario acepta
     * .txt. Se lee como texto (antes salían bytes NUL y "ÿþ" en la cabecera). Un UTF-16 dañado
     * no da 500: se rechaza como CSV no válido.
     */
    public function test_utf16_text_from_excel_is_converted_to_utf8(): void
    {
        $user = User::factory()->create();
        $text = "Nombre\tCiudad\r\n";
        for ($i = 1; $i <= 2000; $i++) {
            $text .= "José {$i} 😀\tBogotá\r\n"; // más de un bloque de lectura y pares sustitutos
        }

        $this->upload($user, 'personas.txt', "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'))
            ->assertSessionHas('success', 'Archivo subido: 2000 filas y 2 columnas.');

        $upload = $user->uploads()->first();
        $this->assertSame("\t", $upload->delimiter);

        $this->actingAs($user)->get("/upload/{$upload->id}")
            ->assertOk()
            ->assertSeeInOrder(['Nombre', 'Ciudad', 'José 1 😀', 'Bogotá'])
            ->assertDontSee("\u{0}")
            ->assertDontSee('ÿþ');

        $this->upload($user, 'roto.txt', "\xFF\xFE".mb_convert_encoding("a\tb\r\n", 'UTF-16LE', 'UTF-8')."\x00\xD8\x31\x00")
            ->assertSessionHasErrors(['csv_file' => 'El archivo está vacío o no es un CSV válido.']);
        $this->assertSame(1, $user->uploads()->count());
    }

    /** Una contraseña enviada como arreglo (password[]=...) es un error de validación, no un 500. */
    public function test_password_fields_sent_as_arrays_are_validation_errors(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/confirm-password', ['password' => ['password']])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => ['password'],
            'password' => 'nueva-clave-123',
            'password_confirmation' => 'nueva-clave-123',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password')->assertRedirect('/profile');

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => ['password']])
            ->assertSessionHasErrorsIn('userDeletion', 'password')->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
