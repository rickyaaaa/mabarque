<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Foto avatar channel (pengganti kotak inisial): pola sama dengan foto sampul — disk "local", disajikan lewat route
 * controller, hanya untuk halaman publik yang tampil. Tanpa foto, kotak inisial tetap dipakai.
 */
class ProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    private User $streamer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->streamer = User::factory()->create(['slug' => 'coldw', 'channel_name' => 'ColdW', 'avatar_initials' => 'CW']);
    }

    private function upload(UploadedFile $file, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->streamer)->post('/api/profile/avatar', ['avatar' => $file], ['Accept' => 'application/json']);
    }

    public function test_streamer_uploads_replaces_and_removes_the_avatar(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 512, 512))->assertOk()->assertJsonPath('message', 'Foto avatar disimpan.');

        $first = $this->streamer->refresh()->avatar_image;
        $this->assertStringStartsWith('profile-avatars/'.$this->streamer->id.'-', $first);
        Storage::disk('local')->assertExists($first);
        $this->getJson('/api/profile')->assertJsonPath('data.avatar_url', route('channel.avatar', ['user' => 'coldw', 'file' => basename($first)]));

        $this->upload(UploadedFile::fake()->image('b.png', 600, 500))->assertOk(); // 1,2:1 masih dianggap persegi
        $second = $this->streamer->refresh()->avatar_image;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        $this->deleteJson('/api/profile/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($this->streamer->refresh()->avatar_image);
    }

    public function test_invalid_avatar_files_are_rejected(): void
    {
        $this->upload(UploadedFile::fake()->create('a.pdf', 50, 'application/pdf'))->assertJsonValidationErrors(['avatar']);
        $this->upload(UploadedFile::fake()->image('kecil.jpg', 200, 200))
            ->assertJsonValidationErrors(['avatar' => 'Foto terlalu kecil — minimal 256×256 px (disarankan 512×512 px).']);
        $this->upload(UploadedFile::fake()->image('besar.jpg', 512, 512)->size(2500))->assertJsonValidationErrors(['avatar' => 'Foto maksimal 2 MB.']);
        $this->upload(UploadedFile::fake()->image('lebar.jpg', 1200, 400))->assertJsonValidationErrors(['avatar' => 'Gunakan gambar persegi, mis. 512×512 px.']);
        $this->upload(UploadedFile::fake()->image('animasi.gif', 512, 512))->assertJsonValidationErrors(['avatar']);

        $this->assertNull($this->streamer->refresh()->avatar_image);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pending_account_and_guest_cannot_change_the_avatar(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 512, 512), User::factory()->pending()->create())->assertForbidden();

        auth()->logout();
        $this->deleteJson('/api/profile/avatar')->assertUnauthorized();
    }

    public function test_avatar_is_served_only_for_visible_public_pages(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 512, 512))->assertOk();
        $file = basename($this->streamer->refresh()->avatar_image);

        $this->get("/api/channels/coldw/avatar/{$file}")->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=604800, public');
        $this->get('/api/channels/coldw/avatar/lain.jpg')->assertNotFound();
        // Nama file sampul tidak bisa dipakai untuk membaca avatar dan sebaliknya.
        $this->get("/api/channels/coldw/cover/{$file}")->assertNotFound();

        $this->streamer->forceFill(['beta_status' => User::BETA_INACTIVE])->save();
        $this->get("/api/channels/coldw/avatar/{$file}")->assertNotFound();
        // Akun nonaktif: URL tidak diberikan supaya halaman Akun tidak menampilkan gambar rusak.
        $this->actingAs($this->streamer->refresh())->get('/account')->assertOk()->assertDontSee('/avatar/', false)->assertSee('CW');
    }

    public function test_pages_show_the_photo_when_present_and_initials_otherwise(): void
    {
        // Tanpa foto: kotak inisial, tanpa avatar besar.
        $this->get('/coldw')->assertOk()->assertDontSee('public-avatar', false)->assertDontSee('/avatar/', false);
        $this->actingAs($this->streamer)->get('/account')->assertOk()->assertDontSee('/avatar/', false);

        $this->upload(UploadedFile::fake()->image('a.jpg', 512, 512))->assertOk();
        $url = route('channel.avatar', ['user' => 'coldw', 'file' => basename($this->streamer->refresh()->avatar_image)], false);

        $this->get('/account')->assertOk()->assertSeeHtml('class="profile-avatar has-photo"')->assertSee($url, false);
        auth()->logout();
        $this->get('/coldw')->assertOk()
            ->assertSeeHtml('class="brand-mark has-photo"')
            ->assertSeeHtml('class="public-avatar"')
            ->assertSeeHtml('alt="Foto ColdW"')
            ->assertSee($url, false);
        $this->getJson('/api/channels/coldw')->assertJsonMissingPath('data.avatar_image')->assertJsonPath('data.avatar_initials', 'CW');

        // File hilang dari disk (mis. terhapus manual di server) → kembali ke inisial, bukan gambar rusak.
        Storage::disk('local')->delete($this->streamer->refresh()->avatar_image);
        $this->get('/coldw')->assertOk()->assertDontSee('public-avatar', false)->assertDontSee('/avatar/', false);
    }
}
