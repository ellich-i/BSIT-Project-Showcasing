<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Row Level Security.
     *
     * The app connects as the restricted role "showcase_app" (NOBYPASSRLS).
     * For each request, Laravel tells Postgres who is logged in with
     * set_config('app.user_id' / 'app.role', ..., true); the policies below
     * read those values through app_user_id() and app_role().
     *
     * Run this migration as the table OWNER (--database=pgsql_owner):
     * owners and superusers skip RLS, which is why the app must NOT use them.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- ===== Helpers: who is the current app user? =====
CREATE OR REPLACE FUNCTION app_user_id() RETURNS bigint
LANGUAGE sql STABLE AS $$ SELECT NULLIF(current_setting('app.user_id', true), '')::bigint $$;

CREATE OR REPLACE FUNCTION app_role() RETURNS text
LANGUAGE sql STABLE AS $$ SELECT NULLIF(current_setting('app.role', true), '') $$;

-- ===== Turn RLS on =====
ALTER TABLE users                ENABLE ROW LEVEL SECURITY;
ALTER TABLE teacher_codes        ENABLE ROW LEVEL SECURITY;
ALTER TABLE projects             ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_media        ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_contributors ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_likes        ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_saves        ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_views        ENABLE ROW LEVEL SECURITY;

-- ===== users =====
CREATE POLICY users_select ON users FOR SELECT USING (true);
CREATE POLICY users_insert ON users FOR INSERT
  WITH CHECK (role IN ('student', 'teacher') OR app_role() = 'admin');
CREATE POLICY users_update ON users FOR UPDATE
  USING (id = app_user_id() OR app_role() = 'admin')
  WITH CHECK (id = app_user_id() OR app_role() = 'admin');
CREATE POLICY users_delete ON users FOR DELETE
  USING (id = app_user_id() OR app_role() = 'admin');

-- ===== teacher_codes (admin only) =====
CREATE POLICY teacher_codes_admin ON teacher_codes FOR ALL
  USING (app_role() = 'admin') WITH CHECK (app_role() = 'admin');

-- Sign-up happens before anyone is logged in, so it cannot read the table.
-- This function redeems a code in one atomic step instead.
CREATE OR REPLACE FUNCTION redeem_teacher_code(p_code text, p_user_id bigint)
RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE n integer;
BEGIN
  UPDATE teacher_codes SET used_by = p_user_id, used_at = now()
   WHERE code = p_code AND used_by IS NULL AND expires_at > now();
  GET DIAGNOSTICS n = ROW_COUNT;
  RETURN n = 1;
END $$;
REVOKE ALL ON FUNCTION redeem_teacher_code(text, bigint) FROM PUBLIC;

-- ===== projects =====
CREATE POLICY projects_select ON projects FOR SELECT
  USING (status = 'approved' OR user_id = app_user_id() OR app_role() IN ('admin', 'teacher'));
CREATE POLICY projects_insert ON projects FOR INSERT
  WITH CHECK (user_id = app_user_id() AND app_role() IN ('student', 'teacher'));
CREATE POLICY projects_update ON projects FOR UPDATE
  USING (user_id = app_user_id() OR app_role() IN ('admin', 'teacher'))
  WITH CHECK (user_id = app_user_id() OR app_role() IN ('admin', 'teacher'));
CREATE POLICY projects_delete ON projects FOR DELETE
  USING (user_id = app_user_id() OR app_role() = 'admin');

-- ===== project_media / project_contributors: follow the parent project =====
CREATE POLICY media_select ON project_media FOR SELECT
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_media.project_id));
CREATE POLICY media_write ON project_media FOR ALL
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_media.project_id
                 AND (p.user_id = app_user_id() OR app_role() = 'admin')))
  WITH CHECK (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_media.project_id
                 AND (p.user_id = app_user_id() OR app_role() = 'admin')));

CREATE POLICY contributors_select ON project_contributors FOR SELECT
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_contributors.project_id));
CREATE POLICY contributors_write ON project_contributors FOR ALL
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_contributors.project_id
                 AND (p.user_id = app_user_id() OR app_role() = 'admin')))
  WITH CHECK (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_contributors.project_id
                 AND (p.user_id = app_user_id() OR app_role() = 'admin')));

-- ===== likes / saves / views =====
CREATE POLICY likes_select ON project_likes FOR SELECT
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_likes.project_id));
CREATE POLICY likes_insert ON project_likes FOR INSERT
  WITH CHECK (user_id = app_user_id()
              AND EXISTS (SELECT 1 FROM projects p WHERE p.id = project_likes.project_id));
CREATE POLICY likes_delete ON project_likes FOR DELETE USING (user_id = app_user_id());

CREATE POLICY saves_own ON project_saves FOR ALL
  USING (user_id = app_user_id()) WITH CHECK (user_id = app_user_id());

CREATE POLICY views_select ON project_views FOR SELECT
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_views.project_id));
CREATE POLICY views_insert ON project_views FOR INSERT WITH CHECK (user_id = app_user_id());
CREATE POLICY views_update ON project_views FOR UPDATE
  USING (user_id = app_user_id()) WITH CHECK (user_id = app_user_id());
SQL);

        // Give the app role the minimum it needs (only if the role exists yet).
        DB::unprepared(<<<'SQL'
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'showcase_app') THEN
    GRANT USAGE ON SCHEMA public TO showcase_app;
    GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO showcase_app;
    GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO showcase_app;
    GRANT EXECUTE ON FUNCTION redeem_teacher_code(text, bigint) TO showcase_app;

    -- tables created by future migrations get the same grants automatically
    ALTER DEFAULT PRIVILEGES IN SCHEMA public
      GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO showcase_app;
    ALTER DEFAULT PRIVILEGES IN SCHEMA public
      GRANT USAGE, SELECT ON SEQUENCES TO showcase_app;

    -- the app has no business touching Laravel's own bookkeeping table
    IF to_regclass('public.migrations') IS NOT NULL THEN
      REVOKE ALL ON migrations FROM showcase_app;
    END IF;
  END IF;
END $$;
SQL);
    }

    public function down(): void
    {
        $policies = [
            'users'                => ['users_select', 'users_insert', 'users_update', 'users_delete'],
            'teacher_codes'        => ['teacher_codes_admin'],
            'projects'             => ['projects_select', 'projects_insert', 'projects_update', 'projects_delete'],
            'project_media'        => ['media_select', 'media_write'],
            'project_contributors' => ['contributors_select', 'contributors_write'],
            'project_likes'        => ['likes_select', 'likes_insert', 'likes_delete'],
            'project_saves'        => ['saves_own'],
            'project_views'        => ['views_select', 'views_insert', 'views_update'],
        ];

        foreach ($policies as $table => $names) {
            foreach ($names as $name) {
                DB::statement("DROP POLICY IF EXISTS {$name} ON {$table}");
            }
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        DB::statement('DROP FUNCTION IF EXISTS redeem_teacher_code(text, bigint)');
        DB::statement('DROP FUNCTION IF EXISTS app_user_id()');
        DB::statement('DROP FUNCTION IF EXISTS app_role()');
    }
};