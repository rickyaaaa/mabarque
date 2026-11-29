<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto avatar channel (pengganti kotak inisial), diatur streamer dari halaman Profil — pola sama dengan foto sampul. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('avatar_image')->nullable()->after('avatar_initials'); // path di disk "local"
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('avatar_image');
        });
    }
};
