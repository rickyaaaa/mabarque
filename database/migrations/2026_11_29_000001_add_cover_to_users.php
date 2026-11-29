<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto sampul (banner ala YouTube) di halaman penonton, diatur streamer dari halaman Profil. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('cover_image')->nullable()->after('profile_accent'); // path di disk "local"
            $table->string('cover_position', 10)->default('center')->after('cover_image'); // top|center|bottom
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['cover_image', 'cover_position']);
        });
    }
};
