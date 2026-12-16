<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One-time access codes that let a teacher sign up (created by an admin).
     * created_by / used_by become NULL if that user is deleted, so the code's
     * history is kept.
     */
    public function up(): void
    {
        Schema::create('teacher_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('label', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at');
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_codes');
    }
};