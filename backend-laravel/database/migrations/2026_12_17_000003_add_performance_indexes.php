<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Indexes chosen from the queries the app really runs (Week 16):
     *
     *  - gallery:        WHERE status = 'approved' ORDER BY created_at DESC
     *  - my submissions: WHERE user_id = ? ORDER BY created_at DESC
     *  - foreign keys:   PostgreSQL does not index them for us, and the
     *                    RLS policies and joins filter on these columns.
     *
     * The old single-column indexes on projects(status) and projects(user_id)
     * are covered by the new composite ones, so we drop them (no duplicates).
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Partial index: only approved rows, already sorted for the gallery.
CREATE INDEX projects_gallery_idx ON projects (created_at DESC) WHERE status = 'approved';

-- Equality column first, sort column last.
CREATE INDEX projects_owner_created_idx ON projects (user_id, created_at DESC);

DROP INDEX IF EXISTS projects_status_index;
DROP INDEX IF EXISTS projects_user_id_index;

CREATE INDEX teacher_codes_created_by_idx ON teacher_codes (created_by);
CREATE INDEX teacher_codes_used_by_idx    ON teacher_codes (used_by);
CREATE INDEX users_role_status_idx        ON users (role, status);
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS projects_gallery_idx;
DROP INDEX IF EXISTS projects_owner_created_idx;
DROP INDEX IF EXISTS teacher_codes_created_by_idx;
DROP INDEX IF EXISTS teacher_codes_used_by_idx;
DROP INDEX IF EXISTS users_role_status_idx;
CREATE INDEX projects_status_index ON projects (status);
CREATE INDEX projects_user_id_index ON projects (user_id);
SQL);
    }
};
