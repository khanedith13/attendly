<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts created before email verification existed never had a way to
     * verify, so login would lock them out once verification is required.
     * They are marked verified at the time of this migration.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    /**
     * The original verified state of these accounts is not recorded, so there
     * is nothing safe to restore.
     */
    public function down(): void
    {
        //
    }
};