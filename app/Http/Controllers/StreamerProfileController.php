<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStreamerProfileRequest;
use App\Models\User;
use App\Services\StreamerProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/profile             — profil milik streamer yang login (halaman pengaturan)
 * PUT /api/profile             — simpan perubahan profil
 * GET /api/channels/{slug}     — identitas publik untuk halaman antrean & overlay
 * POST/DELETE /api/profile/cover          — ganti/hapus foto sampul halaman penonton
 * GET /api/channels/{slug}/cover/{file}   — sajikan foto sampul (publik)
 */
class StreamerProfileController extends Controller
{
    public function show(Request $request, StreamerProfileService $service): JsonResponse
    {
        return response()->json(['data' => $service->settings($request->user())]);
    }

    public function update(UpdateStreamerProfileRequest $request, StreamerProfileService $service): JsonResponse
    {
        $user = $request->user();
        $slugChanged = $request->validated('slug') !== $user->slug;
        $user = $service->update($user, $request->validated());

        return response()->json([
            'data' => $service->settings($user),
            'message' => $slugChanged
                ? "Profil disimpan. Link publik kini ".config('app.public_domain')."/{$user->slug}."
                : 'Profil streamer disimpan.',
        ]);
    }

    public function uploadCover(Request $request, StreamerProfileService $service): JsonResponse
    {
        $request->validate([
            'cover' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=1024,min_height=256'],
        ], [
            'cover.required' => 'Pilih gambar sampul dulu.',
            'cover.image' => 'File harus berupa gambar.',
            'cover.mimes' => 'Format gambar harus JPG, PNG, atau WEBP.',
            'cover.max' => 'Gambar maksimal 5 MB.',
            'cover.dimensions' => 'Gambar terlalu kecil — minimal 1024×256 px (disarankan 2048×512 px).',
        ]);

        $user = $service->replaceCover($request->user(), $request->file('cover'));

        return response()->json(['data' => $service->settings($user), 'message' => 'Foto sampul disimpan.']);
    }

    public function deleteCover(Request $request, StreamerProfileService $service): JsonResponse
    {
        $user = $service->removeCover($request->user());

        return response()->json(['data' => $service->settings($user), 'message' => 'Foto sampul dihapus.']);
    }

    /** File sampul hanya disajikan untuk halaman publik yang memang tampil (akun pending/nonaktif → 404). */
    public function cover(User $user, string $file, StreamerProfileService $service): BinaryFileResponse
    {
        $service->assertPublic($user);
        $path = $user->cover_image;

        abort_if($path === null || basename($path) !== $file || ! Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=604800, immutable']);
    }

    public function publicShow(User $user, StreamerProfileService $service): JsonResponse
    {
        $service->assertPublic($user);

        return response()->json(['data' => $service->publicProfile($user)]);
    }
}
