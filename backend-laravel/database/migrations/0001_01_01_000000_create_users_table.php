<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 20)->default('student');
            $table->string('status', 20)->default('active');
            $table->text('avatar_url')->nullable();
            $table->text('bio')->nullable();
            $table->string('student_id', 30)->nullable()->unique();
            $table->smallInteger('year_level')->nullable();
            $table->string('section', 10)->nullable();
            $table->timestampsTz();
        });

        // Enforced by the database itself, not only by PHP validation.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check
            CHECK (role IN ('student', 'teacher', 'admin'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check
            CHECK (status IN ('active', 'suspended'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};