<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/upload')->assertRedirect('/login');
        $this->post('/upload')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_see_the_upload_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/upload')->assertOk();
    }

    public function test_authenticated_users_can_upload_a_csv(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('datos.csv', "nombre,edad\nAna,30\n");

        $this->actingAs($user)
            ->post('/upload', ['csv_file' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertCount(1, Storage::disk('public')->files('uploads'));
    }
}
