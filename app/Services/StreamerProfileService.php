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
     * Ganti foto sampul. Disimpan di disk "local" (bukan "public": storage:link gagal di Hostinger) dan
     * disajikan lewat route StreamerProfileController::cover. Nama file acak, jadi ganti gambar = URL baru.
     */
    public function replaceCover(User $user, UploadedFile $file): User
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs('profile-covers', $user->id.'-'.Str::lower(Str::random(20)).'.'.$extension, 'local');
        $old = $user->cover_image;

        $user->forceFill(['cover_image' => $path])->save();

        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return $user->refresh();
    }

    public function removeCover(User $user): User
    {
        if ($user->cover_image) {
            Storage::disk('local')->delete($user->cover_image);
        }

        $user->forceFill(['cover_image' => null])->save();

        return $user->refresh();
    }

    /** URL publik sampul (null bila tidak ada) — tidak pernah membocorkan path internal. */
    public function coverUrl(User $user): ?string
    {
        return $user->cover_image
            ? route('channel.cover', ['user' => $user->slug, 'file' => basename($user->cover_image)])
            : null;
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
            'is_live' => $active !== null,
            'live_since' => $active?->started_at,
        ];
    }
}
