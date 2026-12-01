<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Databases seeded before the default became usjr.edu.ph still store the
     * old placeholder domain, which rejects every @usjr.edu.ph sign-up. A
     * domain an admin chose themselves is left untouched.
     */
    public function up(): void
    {
        DB::table('settings')
            ->where('key', 'school_domain')
            ->where('value', 'school.edu.ph')
            ->update(['value' => 'usjr.edu.ph', 'updated_at' => now()]);

        Cache::forget('settings');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'school_domain')
            ->where('value', 'usjr.edu.ph')
            ->update(['value' => 'school.edu.ph', 'updated_at' => now()]);

        Cache::forget('settings');
    }
};