<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaginasRestablecimientoYCacheTest extends TestCase
{
    use RefreshDatabase;

    /**
     * $count cargas del usuario, de la más nueva (índice 0, primera de la página 1) a la más
     * vieja; created_at distinto para que el orden de la lista no dependa del desempate.
     *
     * @return list<Upload>
     */
    private function uploads(User $user, int $count): array
    {
        $uploads = [];
        for ($i = 0; $i < $count; $i++) {
            $path = "uploads/f{$i}.csv";
            Storage::disk('local')->put($path, "a,b\n1,2\n");
            $uploads[] = Upload::forceCreate([
                'user_id' => $user->id,
                'original_name' => "f{$i}.csv",
                'path' => $path,
                'size' => 8,
                'delimiter' => ',',
                'rows' => 1,
                'columns' => 2,
                'created_at' => now()->subMinutes($i),
            ]);
        }

        return $uploads;
    }

    public function test_reset_password_with_a_token_array_is_a_validation_error(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // Con un enlace pendiente el token se comprueba con password_verify: un arreglo daba 500.
        $this->post('/forgot-password', ['email' => $user->email]);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->from('/reset-password/x')->post('/reset-password', [
            'token' => ['x'],
            'email' => $user->email,
            'password' => 'nueva-clave-123',
            'password_confirmation' => 'nueva-clave-123',
        ])->assertRedirect('/reset-password/x')->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_page_past_the_last_one_redirects_to_the_last_page(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->uploads($user, 11);

        $this->actingAs($user)->get('/upload?page=5')->assertRedirect('/upload?page=2');
        $this->actingAs($user)->get('/upload?page=2')->assertOk()
            ->assertSee('f10.csv')
            ->assertDontSee('Todavía no has subido');
    }

    public function test_a_page_past_the_last_one_without_files_redirects_to_the_first_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/upload?page=3')->assertRedirect('/upload');
    }

    public function test_deleting_from_page_two_returns_to_page_two(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $uploads = $this->uploads($user, 12);

        // El formulario de borrar lleva la página en la que está.
        $this->actingAs($user)->get('/upload?page=2')
            ->assertSee('<input type="hidden" name="page" value="2">', false);

        $this->actingAs($user)
            ->delete("/upload/{$uploads[11]->id}", ['page' => 2])
            ->assertRedirect('/upload?page=2')
            ->assertSessionHas('success', 'Archivo eliminado.');

        $this->assertModelMissing($uploads[11]);
        $this->actingAs($user)->get('/upload?page=2')->assertOk()->assertSee('f10.csv');
    }

    public function test_deleting_the_last_file_of_the_last_page_ends_on_the_new_last_page(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $uploads = $this->uploads($user, 11);

        $this->actingAs($user)->followingRedirects()
            ->delete("/upload/{$uploads[10]->id}", ['page' => 2])
            ->assertOk()
            ->assertSee('Archivo eliminado.')
            ->assertSee('f0.csv')
            ->assertDontSee('Todavía no has subido');
    }

    public function test_csv_pages_and_downloads_are_not_stored_by_the_browser(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        [$upload] = $this->uploads($user, 1);

        foreach (['/upload', "/upload/{$upload->id}", "/upload/{$upload->id}/download"] as $url) {
            $cacheControl = (string) $this->actingAs($user)->get($url)->assertOk()->headers->get('Cache-Control');

            $this->assertStringContainsString('no-store', $cacheControl, $url);
            $this->assertStringContainsString('private', $cacheControl, $url);
        }
    }
}
