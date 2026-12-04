<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Verifikasi email kini wajib (User implements MustVerifyEmail).
     * Tanpa backfill, semua user lama dengan email_verified_at NULL akan
     * tertahan di halaman verifikasi email dan tidak bisa masuk panel.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update([
                'email_verified_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: status verifikasi user lama tidak bisa dibedakan
        // lagi setelah backfill dijalankan.
    }
};
