<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            // nullOnDelete: deleting an account keeps its projects
            // (the owner is shown as "Former member").
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->default('');
            $table->string('category', 50)->nullable();
            $table->string('project_type', 30)->nullable();
            $table->text('cover_image')->nullable();
            $table->text('project_url')->nullable();
            $table->text('github_url')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();

            $table->index('status');
            $table->index('user_id');
        });

        // Laravel's schema builder has no array type, so these two use raw SQL.
        DB::statement("ALTER TABLE projects ADD COLUMN technologies TEXT[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE projects ADD COLUMN team_members TEXT[] NOT NULL DEFAULT '{}'");

        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check
            CHECK (status IN ('pending', 'approved', 'rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};