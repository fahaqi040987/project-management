<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Hash plaintext external access passwords (bcrypt format: $2y$ / $2a$ / $2b$).
     * Idempotent: rows already hashed are skipped.
     */
    public function up(): void
    {
        DB::table('external_access')
            ->whereNotNull('password')
            ->get(['id', 'password'])
            ->each(function (object $row): void {
                if (preg_match('/^\$2[aby]\$/', $row->password)) {
                    return;
                }

                DB::table('external_access')
                    ->where('id', $row->id)
                    ->update(['password' => Hash::make($row->password)]);
            });
    }

    public function down(): void
    {
        // Irreversible: hashed passwords cannot be restored to plaintext.
    }
};
