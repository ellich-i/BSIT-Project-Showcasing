<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Week 11 / 16 rule: wrap helper calls in a select, so PostgreSQL works the
     * answer out ONCE per query and not once per row.
     *
     *     app_user_id() = user_id            -- called for every row
     *     (SELECT app_user_id()) = user_id   -- called once
     *
     * We never edit a migration that has already been applied, so the
     * improved policies live in this new migration. The security-definer
     * function also gets search_path = '' with fully qualified names.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- ===== projects =====
DROP POLICY projects_select ON projects;
DROP POLICY projects_insert ON projects;
DROP POLICY projects_update ON projects;
DROP POLICY projects_delete ON projects;

CREATE POLICY projects_select ON projects FOR SELECT
  USING (status = 'approved'
         OR user_id = (SELECT app_user_id())
         OR (SELECT app_role()) IN ('admin', 'teacher'));
CREATE POLICY projects_insert ON projects FOR INSERT
  WITH CHECK (user_id = (SELECT app_user_id()) AND (SELECT app_role()) IN ('student', 'teacher'));
CREATE POLICY projects_update ON projects FOR UPDATE
  USING (user_id = (SELECT app_user_id()) OR (SELECT app_role()) IN ('admin', 'teacher'))
  WITH CHECK (user_id = (SELECT app_user_id()) OR (SELECT app_role()) IN ('admin', 'teacher'));
CREATE POLICY projects_delete ON projects FOR DELETE
  USING (user_id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin');

-- ===== users =====
DROP POLICY users_insert ON users;
DROP POLICY users_update ON users;
DROP POLICY users_delete ON users;

CREATE POLICY users_insert ON users FOR INSERT
  WITH CHECK (role IN ('student', 'teacher') OR (SELECT app_role()) = 'admin');
CREATE POLICY users_update ON users FOR UPDATE
  USING (id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin')
  WITH CHECK (id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin');
CREATE POLICY users_delete ON users FOR DELETE
  USING (id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin');

-- ===== owner-only child tables =====
DROP POLICY media_write ON project_media;
CREATE POLICY media_write ON project_media FOR ALL
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_media.project_id
                 AND (p.user_id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin')))
  WITH CHECK (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_media.project_id
                 AND (p.user_id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin')));

-- A credited person may remove their OWN credit; the owner/admin manage the rest.
DROP POLICY contributors_write ON project_contributors;
CREATE POLICY contributors_write ON project_contributors FOR ALL
  USING (user_id = (SELECT app_user_id())
         OR EXISTS (SELECT 1 FROM projects p WHERE p.id = project_contributors.project_id
                    AND (p.user_id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin')))
  WITH CHECK (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_contributors.project_id
                    AND (p.user_id = (SELECT app_user_id()) OR (SELECT app_role()) = 'admin')));

-- ===== likes / saves / views =====
DROP POLICY likes_insert ON project_likes;
DROP POLICY likes_delete ON project_likes;
CREATE POLICY likes_insert ON project_likes FOR INSERT
  WITH CHECK (user_id = (SELECT app_user_id())
              AND EXISTS (SELECT 1 FROM projects p WHERE p.id = project_likes.project_id));
CREATE POLICY likes_delete ON project_likes FOR DELETE USING (user_id = (SELECT app_user_id()));

DROP POLICY saves_own ON project_saves;
CREATE POLICY saves_own ON project_saves FOR ALL
  USING (user_id = (SELECT app_user_id())) WITH CHECK (user_id = (SELECT app_user_id()));

DROP POLICY views_insert ON project_views;
DROP POLICY views_update ON project_views;
CREATE POLICY views_insert ON project_views FOR INSERT WITH CHECK (user_id = (SELECT app_user_id()));
CREATE POLICY views_update ON project_views FOR UPDATE
  USING (user_id = (SELECT app_user_id())) WITH CHECK (user_id = (SELECT app_user_id()));

-- ===== teacher_codes (admin only) =====
DROP POLICY teacher_codes_admin ON teacher_codes;
CREATE POLICY teacher_codes_admin ON teacher_codes FOR ALL
  USING ((SELECT app_role()) = 'admin') WITH CHECK ((SELECT app_role()) = 'admin');

-- ===== safer security-definer function =====
CREATE OR REPLACE FUNCTION redeem_teacher_code(p_code text, p_user_id bigint)
RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $$
DECLARE n integer;
BEGIN
  UPDATE public.teacher_codes SET used_by = p_user_id, used_at = now()
   WHERE code = p_code AND used_by IS NULL AND expires_at > now();
  GET DIAGNOSTICS n = ROW_COUNT;
  RETURN n = 1;
END $$;
SQL);
    }

    public function down(): void
    {
        // Intentionally empty: the earlier policies still work, only slower.
        // Roll back with: php artisan migrate:rollback --step=1 and re-run if needed.
    }
};
