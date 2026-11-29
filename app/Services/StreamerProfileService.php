<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profil streamer: data untuk halaman pengaturan (privat) dan identitas yang tampil
 * di halaman antrean publik & overlay (publik, tanpa data sensitif).
 */
class StreamerProfileService
{
    /** Warna aksen yang tersedia di halaman pengaturan profil. */
    public const ACCENTS = ['#f8a917', '#d82a1c', '#238b39', '#6b63ff', '#1f9bd1'];

    public const MAIN_ROLE_LABELS = [
        'jungler' => 'Jungler',
        'roamer' => 'Roamer',
        'mid' => 'Mid Lane',
        'gold' => 'Gold Lane',
        'exp' => 'EXP Lane',
        'flex' => 'Flex',
    ];

    /** @param  array<string, mixed>  $attributes  data yang sudah divalidasi */
    public function update(User $user, array $attributes): User
    {
        $user->fill($attributes)->save();

        return $user->refresh();
    }

    /**
     * Gambar profil yang bisa diganti streamer: kolom path, folder penyimpanan, dan nama route sajiannya.
     * Disimpan di disk "local" (bukan "public": storage:link gagal di Hostinger) dan disajikan lewat
     * StreamerProfileController::image. Nama file acak → ganti gambar = URL baru (aman di-cache immutable).
     */
    public const IMAGES = [
        'cover' => ['column' => 'cover_image', 'folder' => 'profile-covers', 'route' => 'channel.cover'],
        'avatar' => ['column' => 'avatar_image', 'folder' => 'profile-avatars', 'route' => 'channel.avatar'],
    ];

    public function replaceImage(User $user, string $kind, UploadedFile $file): User
    {
        ['column' => $column, 'folder' => $folder] = self::IMAGES[$kind];
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs($folder, $user->id.'-'.Str::lower(Str::random(20)).'.'.$extension, 'local');
        $old = $user->{$column};

        $user->forceFill([$column => $path])->save();

        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return $user->refresh();
    }

    public function removeImage(User $user, string $kind): User
    {
        $column = self::IMAGES[$kind]['column'];

        if ($user->{$column}) {
            Storage::disk('local')->delete($user->{$column});
        }

        $user->forceFill([$column => null])->save();

        return $user->refresh();
    }

    /**
     * URL publik gambar, atau null bila tidak ada. Juga null bila halaman publik tidak tampil (akun pending/
     * nonaktif): route sajian menolak akun itu, jadi URL-nya hanya akan menjadi gambar rusak.
     */
    public function imageUrl(User $user, string $kind): ?string
    {
        ['column' => $column, 'route' => $route] = self::IMAGES[$kind];

        // File yang hilang dari disk (mis. terhapus manual) → anggap tidak ada, jangan pasang gambar rusak.
        return $user->{$column} && $this->isPublic($user) && Storage::disk('local')->exists($user->{$column})
            ? route($route, ['user' => $user->slug, 'file' => basename($user->{$column})])
            : null;
    }

    /** Path file gambar yang boleh disajikan untuk nama file tertentu, atau null (→ 404). */
    public function servableImagePath(User $user, string $kind, string $file): ?string
    {
        $path = $user->{self::IMAGES[$kind]['column']};

        return $this->isPublic($user) && $path !== null && basename($path) === $file && Storage::disk('local')->exists($path)
            ? Storage::disk('local')->path($path)
            : null;
    }

    public function replaceCover(User $user, UploadedFile $file): User
    {
        return $this->replaceImage($user, 'cover', $file);
    }

    public function removeCover(User $user): User
    {
        return $this->removeImage($user, 'cover');
    }

    public function coverUrl(User $user): ?string
    {
        return $this->imageUrl($user, 'cover');
    }

    public function avatarUrl(User $user): ?string
    {
        return $this->imageUrl($user, 'avatar');
    }

    public function coverPosition(User $user): string
    {
        return in_array($user->cover_position, User::COVER_POSITIONS, true) ? $user->cover_position : 'center';
    }

    /** Hanya streamer dengan akses beta aktif yang punya halaman publik. */
    public function isPublic(User $user): bool
    {
        return $user->isStreamer() && $user->beta_status === User::BETA_ACTIVE;
    }

    public function assertPublic(User $user): void
    {
        abort_unless($this->isPublic($user), 404);
    }

    /** Untuk halaman pengaturan profil milik streamer sendiri. */
    public function settings(User $user): array
    {
        return [
            'channel_name' => $user->channel_name,
            'slug' => $user->slug,
            'tagline' => $user->tagline,
            'main_role' => $user->main_role,
            'live_schedule' => $user->live_schedule,
            'avatar_initials' => $user->avatar_initials,
            'profile_accent' => $user->profile_accent,
            'email' => $user->email,
            'public_url' => url('/'.$user->slug),
            'beta_status' => $user->beta_status,
            'cover_url' => $this->coverUrl($user),
            'cover_position' => $this->coverPosition($user),
            'avatar_url' => $this->avatarUrl($user),
        ];
    }

    /** Identitas publik — dipakai halaman antrean penonton & overlay. Tanpa email/role/status beta. */
    public function publicProfile(User $user): array
    {
        $active = $user->liveSessions()->active()->latest('started_at')->first(['id', 'started_at']);

        return [
            'channel_name' => $user->channel_name,
            'slug' => $user->slug,
            'tagline' => $user->tagline,
            'main_role' => $user->main_role ? self::MAIN_ROLE_LABELS[$user->main_role] ?? null : null,
            'live_schedule' => $user->live_schedule,
            'avatar_initials' => $user->avatar_initials_label,
            'accent' => $user->profile_accent,
            'cover_url' => $this->coverUrl($user),
            'cover_position' => $this->coverPosition($user),
            'avatar_url' => $this->avatarUrl($user),
            'is_live' => $active !== null,
            'live_since' => $active?->started_at,
        ];
    }
}
