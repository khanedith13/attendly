<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_selfies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->enum('direction', ['in', 'out']);
            $table->string('mime_type', 50);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['attendance_id', 'direction'], 'unique_attendance_selfie');
        });

        // Laravel's binary() is a 64 KB BLOB; selfies may be up to 5 MB.
        DB::statement(
            'ALTER TABLE attendance_selfies ADD image MEDIUMBLOB NOT NULL AFTER mime_type'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_selfies');
    }
};