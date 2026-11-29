<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $name = 'datos.csv', string $content = "nombre,edad\nAna,30\nLuis,41\n"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/upload')->assertRedirect('/login');
        $this->post('/upload')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_see_the_upload_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/upload')->assertOk()->assertSee('Todavía no has subido');
    }

    public function test_a_csv_is_stored_privately_and_summarized(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/upload', ['csv_file' => $this->csv()])
            ->assertRedirect('/upload')
            ->assertSessionHas('success');

        // Disco privado y nunca el público (servido por /storage).
        $this->assertCount(1, Storage::disk('local')->files('uploads'));
        $this->assertCount(0, Storage::disk('public')->allFiles());

        $upload = $user->uploads()->first();
        $this->assertSame('datos.csv', $upload->original_name);
        $this->assertSame(2, $upload->rows);
        $this->assertSame(2, $upload->columns);
        // El nombre en disco lo genera el servidor, no el cliente.
        $this->assertStringNotContainsString('datos', $upload->path);
    }

    public function test_semicolon_csv_with_bom_is_detected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv('co.csv', "\xEF\xBB\xBFid;ciudad\n1;Cali\n2;Bogotá\n3;Medellín\n")]);

        $upload = $user->uploads()->first();
        $this->assertSame(';', $upload->delimiter);
        $this->assertSame(3, $upload->rows);

        $preview = CsvReader::preview(Storage::disk('local')->path($upload->path), ';');
        $this->assertSame(['id', 'ciudad'], $preview['header']);
        $this->assertSame(['1', 'Cali'], $preview['rows'][0]);
    }

    public function test_delimiter_is_detected_past_blank_lines_and_multiline_headers(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        // Línea vacía antes de la cabecera, y cabecera con un salto de línea dentro de las
        // comillas (Alt+Enter en Excel): el separador sale del primer registro, no de la
        // primera línea física.
        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv('a.csv', "\nid;ciudad\n1;Cali\n")]);
        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv('b.csv', "\"Fecha de\nnacimiento\";ciudad\n1990-01-02;Cali\n")]);

        [$blank, $multiline] = $user->uploads()->orderBy('id')->get()->all();
        $this->assertSame(';', $blank->delimiter);
        $this->assertSame(2, $blank->columns);
        $this->assertSame(';', $multiline->delimiter);
        $this->assertSame(1, $multiline->rows);

        $preview = CsvReader::preview(Storage::disk('local')->path($multiline->path), $multiline->delimiter);
        $this->assertSame(["Fecha de\nnacimiento", 'ciudad'], $preview['header']);
        $this->assertSame(['1990-01-02', 'Cali'], $preview['rows'][0]);
    }

    public function test_empty_and_non_csv_files_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv('vacio.csv', '')])
            ->assertSessionHasErrors('csv_file');
        $this->actingAs($user)->post('/upload', ['csv_file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')])
            ->assertSessionHasErrors('csv_file');

        $this->assertSame(0, Upload::count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_owner_can_preview_download_and_delete(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv()]);
        $upload = $user->uploads()->first();

        $this->actingAs($user)->get(route('upload.show', $upload))->assertOk()->assertSee('Ana');
        $this->actingAs($user)->get(route('upload.download', $upload))->assertOk()->assertDownload('datos.csv');

        $this->actingAs($user)->delete(route('upload.destroy', $upload))->assertRedirect('/upload');
        $this->assertSame(0, Upload::count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_other_users_cannot_access_someone_elses_file(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $this->actingAs($owner)->post('/upload', ['csv_file' => $this->csv()]);
        $upload = $owner->uploads()->first();

        $this->actingAs($intruder)->get(route('upload.show', $upload))->assertNotFound();
        $this->actingAs($intruder)->get(route('upload.download', $upload))->assertNotFound();
        $this->actingAs($intruder)->delete(route('upload.destroy', $upload))->assertNotFound();
        $this->assertSame(1, Upload::count());
    }

    public function test_deleting_the_account_removes_its_csv_files_but_not_others(): void
    {
        Storage::fake('local');
        $leaving = User::factory()->create();
        $staying = User::factory()->create();
        $this->actingAs($leaving)->post('/upload', ['csv_file' => $this->csv('a.csv')]);
        $this->actingAs($leaving)->post('/upload', ['csv_file' => $this->csv('b.csv')]);
        $this->actingAs($staying)->post('/upload', ['csv_file' => $this->csv('c.csv')]);
        $kept = $staying->uploads()->first()->path;
        $this->assertCount(3, Storage::disk('local')->allFiles());

        $this->actingAs($leaving)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertNull($leaving->fresh());
        $this->assertSame([$kept], Storage::disk('local')->allFiles());
        $this->assertSame(1, Upload::count());
    }

    public function test_a_file_missing_on_disk_is_404_and_can_still_be_deleted(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->actingAs($user)->post('/upload', ['csv_file' => $this->csv()]);
        $upload = $user->uploads()->first();
        Storage::disk('local')->delete($upload->path);

        $this->actingAs($user)->get(route('upload.show', $upload))->assertNotFound();
        $this->actingAs($user)->get(route('upload.download', $upload))->assertNotFound();
        $this->actingAs($user)->delete(route('upload.destroy', $upload))->assertRedirect('/upload');
        $this->assertSame(0, Upload::count());
    }
}
