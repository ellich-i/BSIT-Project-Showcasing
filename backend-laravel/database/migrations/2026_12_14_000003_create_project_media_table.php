<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Photos, videos, documents and links of a project, each with a caption. */
    public function up(): void
    {
        Schema::create('project_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('media_type', 20);
            $table->text('url');
            $table->string('original_name', 255)->nullable();
            $table->text('caption')->default('');
            $table->timestampTz('created_at')->useCurrent();

            $table->index('project_id');
        });

        DB::statement("ALTER TABLE project_media ADD CONSTRAINT project_media_type_check
            CHECK (media_type IN ('image', 'video', 'document', 'link'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('project_media');
    }
};