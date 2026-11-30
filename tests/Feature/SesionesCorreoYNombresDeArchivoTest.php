<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SesionesCorreoYNombresDeArchivoTest extends TestCase
{
    use RefreshDatabase;

    /** Cambia de equipo: sin usuario en memoria ni la sesión del anterior. */
    private function otroEquipo(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function cambiarContrasena(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'otra-clave-segura',
            'password_confirmation' => 'otra-clave-segura',
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        // El equipo que la cambió sigue dentro.
        $this->get('/upload')->assertOk();
    }

    public function test_changing_the_password_closes_the_other_open_sessions(): void
    {
        $user = User::factory()->create();

        // Equipo A (p. ej. el del trabajo): inicia sesión y deja la pestaña abierta.
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/upload')->assertOk();
        $sesionA = session()->all();

        // Equipo B: el usuario cambia la contraseña desde su perfil.
        $this->otroEquipo();
        $this->cambiarContrasena($user);

        // El equipo A ya no ve los CSV con la contraseña vieja.
        $this->otroEquipo();
        $this->withSession($sesionA)->get('/upload')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_email_with_capital_letters_can_log_in(): void
    {
        $user = User::factory()->create(['email' => 'ana.perez@example.com']);

        $this->post('/login', ['email' => 'Ana.Perez@example.com', 'password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_with_capital_letters_can_reset_the_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana.perez@example.com']);

        $this->post('/forgot-password', ['email' => 'Ana.Perez@example.com'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => 'Ana.Perez@example.com',
                'password' => 'otra-clave-segura',
                'password_confirmation' => 'otra-clave-segura',
            ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

            return Hash::check('otra-clave-segura', $user->fresh()->password);
        });
    }

    public function test_quotes_and_line_breaks_escaped_by_the_browser_are_decoded_in_the_file_name(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        // Así llega a PHP «Informe "Q3".csv» desde Chrome, Firefox o Safari (norma HTML de
        // multipart/form-data: " → %22, LF → %0A, CR → %0D); PHP no lo decodifica.
        foreach (['Informe %22Q3%22.csv', 'ventas%0D%0Anoviembre.csv', '%0A%0D.csv'] as $name) {
            $this->actingAs($user)
                ->post('/upload', ['csv_file' => UploadedFile::fake()->createWithContent($name, "a,b\n1,2\n")])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(
            ['Informe "Q3".csv', 'ventas noviembre.csv', '.csv'],
            $user->uploads()->orderBy('id')->pluck('original_name')->all(),
        );

        $this->get('/upload')->assertOk()->assertSee('Informe "Q3".csv')->assertDontSee('%22');

        $upload = $user->uploads()->orderBy('id')->first();
        $disposition = $this->get(route('upload.download', $upload))->assertOk()->headers->get('Content-Disposition');
        $this->assertStringContainsString('filename="Informe \\"Q3\\".csv"', $disposition);
    }
}
