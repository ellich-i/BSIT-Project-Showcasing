<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Likes, saves and views. The composite primary key (user_id, project_id)
     * means a user can like / save / count as a viewer of a project only once.
     */
    public function up(): void
    {
        Schema::create('project_likes', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['user_id', 'project_id']);
            $table->index('project_id');
        });

        Schema::create('project_saves', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['user_id', 'project_id']);
        });
        // "My saved projects, newest first" needs a descending index (raw SQL).
        DB::statement('CREATE INDEX project_saves_user_idx ON project_saves (user_id, created_at DESC)');

        Schema::create('project_views', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('first_viewed_at')->useCurrent();
            $table->timestampTz('last_viewed_at')->useCurrent();

            $table->primary(['user_id', 'project_id']);
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_views');
        Schema::dropIfExists('project_saves');
        Schema::dropIfExists('project_likes');
    }
};