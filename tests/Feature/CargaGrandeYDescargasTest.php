<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CargaGrandeYDescargasTest extends TestCase
{
    use RefreshDatabase;

    private const TOO_LARGE = 'El archivo no se pudo subir: el tamaño máximo es 2 MB.';

    /** Content-Length de una petición que supera post_max_size (PHP la deja sin cuerpo). */
    private function oversizedContentLength(): int
    {
        $ini = (string) ini_get('post_max_size');
        $bytes = (int) $ini * match (strtoupper(substr($ini, -1))) {
            'K' => 1024,
            'M' => 1024 ** 2,
            'G' => 1024 ** 3,
            default => 1,
        };

        if ($bytes <= 0) {
            $this->markTestSkipped('post_max_size no tiene límite en este PHP.');
        }

        return $bytes + 1;
    }

    /**
     * Aplica la comprobación CSRF real (en pruebas Laravel la omite). El middleware del
     * grupo web es PreventRequestForgery; ValidateCsrfToken es un alias obsoleto.
     */
    private function enforceCsrf(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    private function storeUpload(User $user, string $name, string $content = "a,b\n1,2\n"): Upload
    {
        $path = "uploads/{$user->id}-".md5($name).'.csv';
        Storage::disk('local')->put($path, $content);

        return $user->uploads()->create([
            'original_name' => $name,
            'path' => $path,
            'size' => strlen($content),
            'delimiter' => ',',
            'rows' => 1,
            'columns' => 2,
        ]);
    }

    public function test_a_request_over_post_max_size_returns_to_the_form_with_the_size_message(): void
    {
        $user = User::factory()->create();
        // PHP descarta el cuerpo entero, también el _token: si ValidatePostSize no corre
        // antes de la comprobación CSRF, la respuesta sería un 419 en lugar del mensaje.
        $this->enforceCsrf();

        $response = $this->actingAs($user)->from('/upload')
            ->call('POST', '/upload', [], [], [], ['CONTENT_LENGTH' => $this->oversizedContentLength()]);

        $response->assertRedirect(route('upload.form'));
        $response->assertSessionHasErrors(['csv_file' => self::TOO_LARGE]);
        $this->get('/upload')->assertOk()->assertSee(self::TOO_LARGE);
        $this->assertSame(0, Upload::count());
    }

    public function test_web_group_has_a_single_csrf_check_after_the_post_size_check(): void
    {
        $this->get('/up');
        $web = $this->app['router']->getMiddlewareGroups()['web'];
        $csrf = array_values(array_filter($web, fn ($m) => is_a($m, PreventRequestForgery::class, true)));

        $this->assertSame([PreventRequestForgery::class], $csrf);
        $this->assertGreaterThan(
            array_search(ValidatePostSize::class, $web, true),
            array_search(PreventRequestForgery::class, $web, true)
        );
    }

    public function test_a_normal_post_without_token_is_still_rejected(): void
    {
        $this->enforceCsrf();

        $this->actingAs(User::factory()->create())->post('/upload')->assertStatus(419);
    }

    public function test_other_routes_over_post_max_size_keep_the_413_response(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->call('PATCH', '/profile', [], [], [], ['CONTENT_LENGTH' => $this->oversizedContentLength()])
            ->assertStatus(413);
    }

    public function test_upload_form_gives_the_browser_the_limit_and_the_message(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/upload')
            ->assertOk()
            ->assertSee('data-max-file-bytes="2097152"', false)
            ->assertSee('data-file-too-large="'.e(self::TOO_LARGE).'"', false)
            ->assertSee('id="csv_file_size_error"', false);
    }

    public function test_files_up_to_the_limit_are_still_accepted(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $content = "a,b\n".str_repeat("1,2\n", 2048 * 1024 / 4 - 1);
        $this->assertSame(2048 * 1024, strlen($content));

        $this->actingAs($user)->post('/upload', [
            'csv_file' => UploadedFile::fake()->createWithContent('limite.csv', $content),
        ])->assertRedirect(route('upload.form'))->assertSessionHasNoErrors();
    }

    public function test_download_of_a_name_without_ascii_letters_and_without_extension(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        // Laravel deja vacío el nombre ASCII de respaldo y Symfony lanzaba una excepción (500).
        $upload = $this->storeUpload($user, '数据');

        $response = $this->actingAs($user)->get(route('upload.download', $upload));

        $response->assertOk();
        $this->assertSame(
            "attachment; filename=archivo.csv; filename*=utf-8''%E6%95%B0%E6%8D%AE",
            $response->headers->get('Content-Disposition')
        );
        $this->assertSame("a,b\n1,2\n", $response->streamedContent());
    }

    public function test_download_fallback_names_for_special_characters(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $cases = [
            '😀' => "attachment; filename=archivo.csv; filename*=utf-8''%F0%9F%98%80",
            'שלום.csv' => "attachment; filename=archivo.csv; filename*=utf-8''%D7%A9%D7%9C%D7%95%D7%9D.csv",
            'ñandú 100%.csv' => "attachment; filename=\"nandu 100.csv\"; filename*=utf-8''%C3%B1and%C3%BA%20100%25.csv",
            'ventas.csv' => 'attachment; filename=ventas.csv',
        ];

        foreach ($cases as $name => $expected) {
            $upload = $this->storeUpload($user, $name);

            $response = $this->actingAs($user)->get(route('upload.download', $upload));

            $response->assertOk();
            $this->assertSame($expected, $response->headers->get('Content-Disposition'), $name);
        }
    }

    public function test_uploads_from_the_same_second_are_listed_newest_first_across_pages(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-11-30 10:00:00');
        $user = User::factory()->create();

        foreach (range(1, 12) as $i) {
            $this->storeUpload($user, sprintf('carga-%02d.csv', $i));
        }

        $first = $this->actingAs($user)->get('/upload')->assertOk();
        $first->assertSeeInOrder(array_map(fn ($i) => sprintf('carga-%02d.csv', $i), range(12, 3)));
        $first->assertDontSee('carga-02.csv')->assertDontSee('carga-01.csv');

        $this->get('/upload?page=2')->assertOk()
            ->assertSeeInOrder(['carga-02.csv', 'carga-01.csv'])
            ->assertDontSee('carga-03.csv');
    }
}
