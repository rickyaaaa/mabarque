<?php

namespace Tests\Feature;

use App\Models\LiveSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Halaman web: proteksi login/beta, halaman publik /{slug}, dan aset prototipe yang dipindah ke public/. */
class WebPagesTest extends TestCase
{
    use RefreshDatabase;

    private const DASHBOARD_PAGES = ['/dashboard', '/live-session', '/match-count', '/vip-packages', '/donations', '/overlay-settings'];

    public function test_root_shows_landing_for_guests_and_redirects_signed_in_users(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Kelola giliran')
            ->assertSee('Viewer bisa cek sisa game sendiri')
            ->assertSee('href="/signup"', false)
            ->assertSee('href="/login"', false);
    }

    /** Landing selalu bisa dibuka; saat login tombolnya menuju halaman kerja masing-masing (bukan Masuk/Daftar). */
    public function test_landing_is_visible_when_logged_in_with_home_button(): void
    {
        foreach ([
            [User::factory()->create(), '/live-session', 'Buka dashboard'],
            [User::factory()->pending()->create(), '/account', 'Buka akun'],
            [User::factory()->superAdmin()->create(), '/admin', 'Buka panel admin'],
        ] as [$user, $home, $label]) {
            $this->actingAs($user)->get('/')->assertOk()
                ->assertSee('Kelola giliran')
                ->assertSee($label)
                ->assertSee('href="'.$home.'"', false)
                ->assertDontSee('href="/signup"', false)
                ->assertDontSee('href="/login"', false)
                ->assertDontSee('Sudah punya akun? Masuk');
            auth()->logout();
        }
    }

    public function test_landing_shows_coldw_social_proof(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Sudah dipakai di live streamer')
            ->assertSee('ColdW menggunakan Mabarku')
            ->assertSee('href="https://www.youtube.com/@ColdW6"', false)
            ->assertSee('images/coldw-profile.png', false)
            ->assertSee('images/coldw-live-example.png', false)
            ->assertSee('images/coldw-live-lobby.webp', false) // cuplikan kedua (crop kamera + overlay)
            ->assertDontSee('lp-testimonial', false); // testimoni tersembunyi sampai owner mengisi kutipan asli

        $this->assertFileExists(public_path('images/coldw-live-lobby.webp'));
    }

    public function test_guest_pages_render_with_csrf_and_api_helper(): void
    {
        foreach (['/login', '/signup', '/forgot-password'] as $page) {
            $this->get($page)->assertOk()->assertSee('name="csrf-token"', false)->assertSee('js/api.js', false);
        }
    }

    public function test_logged_in_user_is_sent_away_from_login_and_signup(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/login')->assertRedirect('/live-session');
        $this->get('/signup')->assertRedirect('/live-session');
        $this->get('/forgot-password')->assertOk(); // link reset dari email harus tetap bisa dibuka
    }

    public function test_dashboard_pages_require_login(): void
    {
        foreach ([...self::DASHBOARD_PAGES, '/account', '/profile'] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
    }

    public function test_pending_streamer_is_redirected_to_account_with_notice(): void
    {
        $this->actingAs(User::factory()->pending()->create());

        foreach (self::DASHBOARD_PAGES as $page) {
            $this->get($page)->assertRedirect('/account')->assertSessionHas('beta_notice');
        }

        $this->get('/account')->assertOk()->assertSee('Menunggu persetujuan');
        $this->get('/profile')->assertOk();
    }

    public function test_active_streamer_can_open_every_page(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([...self::DASHBOARD_PAGES, '/account', '/profile'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_dashboard_exposes_persistent_theme_toggle(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('mabarku-theme', false)
            ->assertSee('Mode gelap');
    }

    /**
     * Akun & Profil adalah halaman lepas (tidak memakai layouts.dashboard). Bug 2026-11-29: script tema tidak
     * dimuat di sana, sehingga dark mode tidak berlaku dan tombol "Mode gelap" tidak melakukan apa-apa.
     */
    public function test_standalone_account_and_profile_pages_apply_the_theme(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/account', '/profile', '/dashboard'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            // Tema diterapkan di <head> (sebelum CSS dirender) dan tombolnya punya handler klik.
            $head = substr($html, 0, (int) strpos($html, '</head>'));
            $this->assertStringContainsString("document.documentElement.dataset.theme = theme", $head, "{$path}: script tema belum di <head>");
            $this->assertStringContainsString('data-theme-toggle', $html, "{$path}: tombol tema hilang");
            $this->assertStringContainsString("localStorage.setItem('mabarku-theme', theme)", $html, "{$path}: handler tombol tema belum dimuat");
            // Ganti nama 2026-11-29: kunci lama dipindahkan supaya pilihan tema user tidak hilang.
            $this->assertStringContainsString("localStorage.removeItem('mabarqueue-theme')", $head, "{$path}: migrasi kunci tema lama hilang");
        }
    }

    /** Ganti nama 2026-11-29: merek baru tampil, dan teks domain link publik diambil dari config (domain belum aktif). */
    public function test_brand_is_mabarku_and_public_domain_comes_from_config(): void
    {
        config(['app.public_domain' => 'contoh-domain.id']);
        $user = User::factory()->create(['slug' => 'andra']);
        $this->actingAs($user);

        $this->get('/dashboard')->assertOk()->assertSee('Mabarku')->assertDontSee('MabarQueue')->assertSeeHtml('class="brand-mark" aria-hidden="true">MB<');
        $this->get('/account')->assertOk()->assertSee('contoh-domain.id/andra')->assertDontSee('mabarqueue.id');
        $this->get('/profile')->assertOk()
            ->assertSeeHtml('<span>contoh-domain.id/</span>')
            ->assertSeeHtml('data-public-domain="contoh-domain.id"');

        $this->putJson('/api/profile', ['channel_name' => 'Andra', 'slug' => 'andra-baru', 'profile_accent' => '#6b63ff'])
            ->assertOk()->assertJsonPath('message', 'Profil disimpan. Link publik kini contoh-domain.id/andra-baru.');

        auth()->logout();
        $this->get('/')->assertOk()->assertSee('Mabarku')->assertDontSee('MabarQueue');
        $this->get('/login')->assertOk()->assertSee('Mabarku');
    }

    public function test_account_page_shows_real_workspace_data(): void
    {
        $user = User::factory()->create(['channel_name' => 'Andra Rizky', 'slug' => 'andra', 'email' => 'andra@example.com']);
        $session = LiveSession::create(['user_id' => $user->id, 'title' => 'Rabu malam bareng viewer', 'status' => 'active', 'started_at' => now()]);
        $session->queueEntries()->createMany([
            ['player_name' => 'Raka', 'matches_total' => 3, 'status' => 'ready', 'position' => 1],
            ['player_name' => 'Nadia', 'matches_total' => 1, 'status' => 'offline', 'position' => 2],
        ]);

        $this->actingAs($user)->get('/account')
            ->assertOk()
            ->assertSee('Andra Rizky')
            ->assertSee('@andra')
            ->assertSee('andra@example.com')
            ->assertSee('Rabu malam bareng viewer')
            ->assertSee('2 pemain')
            ->assertSee('1 siap bermain · 1 offline')
            ->assertSee('Belum terhubung')
            ->assertDontSee('Data tiruan');
    }

    public function test_public_channel_page_by_slug(): void
    {
        User::factory()->create(['slug' => 'andra', 'channel_name' => 'Andra Rizky']);
        User::factory()->pending()->create(['slug' => 'baru']);

        $this->get('/andra')->assertOk()->assertSee('Andra Rizky')->assertSee('data-channel-id="andra"', false);
        $this->get('/ANDRA')->assertOk();
        $this->get('/baru')->assertNotFound();
        $this->get('/tidak-ada')->assertNotFound();
    }

    public function test_page_paths_are_reserved_slugs(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Penyusup', 'email' => 'x@example.com', 'handle' => 'dashboard',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'consent' => true,
        ])->assertJsonValidationErrors(['handle']);
    }

    public function test_prototype_assets_are_served_from_public(): void
    {
        foreach (['css/styles.css', 'css/login.css', 'js/api.js', 'js/login.js', 'js/profile-settings.js'] as $asset) {
            $this->assertFileExists(public_path($asset));
        }
    }
}
