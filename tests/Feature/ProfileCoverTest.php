<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Foto sampul (banner ala YouTube) di halaman penonton: diunggah streamer dari halaman Profil, disimpan di disk
 * "local" (storage:link gagal di Hostinger) dan disajikan lewat route controller.
 */
class ProfileCoverTest extends TestCase
{
    use RefreshDatabase;

    private User $streamer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->streamer = User::factory()->create(['slug' => 'coldw', 'channel_name' => 'ColdW']);
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->streamer)->post('/api/profile/cover', ['cover' => $file], ['Accept' => 'application/json']);
    }

    public function test_streamer_uploads_replaces_and_removes_the_cover(): void
    {
        $this->upload(UploadedFile::fake()->image('sampul.jpg', 2048, 512))
            ->assertOk()->assertJsonPath('message', 'Foto sampul disimpan.');

        $first = $this->streamer->refresh()->cover_image;
        $this->assertStringStartsWith('profile-covers/'.$this->streamer->id.'-', $first);
        Storage::disk('local')->assertExists($first);
        $this->getJson('/api/profile')->assertJsonPath('data.cover_url', route('channel.cover', ['user' => 'coldw', 'file' => basename($first)]));

        // Ganti: file lama terhapus, URL berubah (nama acak → aman di-cache lama).
        $this->upload(UploadedFile::fake()->image('baru.png', 1600, 400))->assertOk();
        $second = $this->streamer->refresh()->cover_image;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        $this->deleteJson('/api/profile/cover')->assertOk()->assertJsonPath('data.cover_url', null);
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($this->streamer->refresh()->cover_image);
    }

    public function test_invalid_cover_files_are_rejected(): void
    {
        $this->upload(UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf'))->assertJsonValidationErrors(['cover']);
        $this->upload(UploadedFile::fake()->image('kecil.jpg', 800, 200))
            ->assertJsonValidationErrors(['cover' => 'Gambar terlalu kecil — minimal 1024×256 px (disarankan 2048×512 px).']);
        $this->upload(UploadedFile::fake()->image('besar.jpg', 2048, 512)->size(6000))->assertJsonValidationErrors(['cover' => 'Gambar maksimal 5 MB.']);
        $this->upload(UploadedFile::fake()->image('animasi.gif', 2048, 512))->assertJsonValidationErrors(['cover']);

        $this->assertNull($this->streamer->refresh()->cover_image);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pending_account_cannot_upload_and_guest_cannot_change_anything(): void
    {
        $pending = User::factory()->pending()->create();
        $this->actingAs($pending)->post('/api/profile/cover', ['cover' => UploadedFile::fake()->image('c.jpg', 2048, 512)], ['Accept' => 'application/json'])
            ->assertForbidden();

        auth()->logout();
        $this->deleteJson('/api/profile/cover')->assertUnauthorized();
    }

    public function test_cover_is_served_only_for_visible_public_pages(): void
    {
        $this->upload(UploadedFile::fake()->image('sampul.jpg', 2048, 512))->assertOk();
        $file = basename($this->streamer->refresh()->cover_image);

        $this->get("/api/channels/coldw/cover/{$file}")->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=604800, public');
        $this->get('/api/channels/coldw/cover/lain.jpg')->assertNotFound();

        // Akun dinonaktifkan → halaman publik hilang, sampulnya juga.
        $this->streamer->forceFill(['beta_status' => User::BETA_INACTIVE])->save();
        $this->get("/api/channels/coldw/cover/{$file}")->assertNotFound();
    }

    public function test_public_page_shows_banner_only_when_a_cover_exists(): void
    {
        $this->get('/coldw')->assertOk()->assertDontSee('public-cover', false);

        $this->upload(UploadedFile::fake()->image('sampul.jpg', 2048, 512))->assertOk();
        $this->actingAs($this->streamer)->putJson('/api/profile', [
            'channel_name' => 'ColdW', 'slug' => 'coldw', 'profile_accent' => '#1f9bd1', 'cover_position' => 'top',
        ])->assertOk()->assertJsonPath('data.cover_position', 'top');

        $file = basename($this->streamer->refresh()->cover_image);
        auth()->logout();
        $this->get('/coldw')->assertOk()
            ->assertSeeHtml('<figure class="public-cover is-top">')
            ->assertSeeHtml('alt="Sampul channel ColdW"')
            ->assertSee("/api/channels/coldw/cover/{$file}", false);
        $this->getJson('/api/channels/coldw')->assertJsonPath('data.cover_position', 'top')->assertJsonMissingPath('data.cover_image');
    }

    public function test_cover_position_is_validated_and_optional(): void
    {
        $this->actingAs($this->streamer);
        $base = ['channel_name' => 'ColdW', 'slug' => 'coldw', 'profile_accent' => '#1f9bd1'];

        $this->putJson('/api/profile', $base + ['cover_position' => 'kiri'])->assertJsonValidationErrors(['cover_position']);
        $this->putJson('/api/profile', $base + ['cover_position' => 'bottom'])->assertOk();
        // Klien tanpa field ini (mis. versi lama) tidak mengubah posisi.
        $this->putJson('/api/profile', $base)->assertOk()->assertJsonPath('data.cover_position', 'bottom');
    }
}
