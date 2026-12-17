<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalization (1NF -> 3NF).
     *
     * projects.technologies was a TEXT[] column: several values in one cell,
     * which breaks First Normal Form. We move them to their own table and
     * join them back with a pivot table (many-to-many, Week 10).
     *
     * projects.team_members was a TEXT[] of names that only repeated what
     * project_contributors already says, so we drop it.
     *
     * Existing rows are copied over first, so no data is lost.
     */
    public function up(): void
    {
        Schema::create('technologies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
        });

        Schema::create('project_technology', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('technology_id')->constrained()->cascadeOnDelete();

            // Stops the same technology from being added to a project twice.
            $table->primary(['project_id', 'technology_id']);
            $table->index('technology_id');
        });

        DB::unprepared(<<<'SQL'
INSERT INTO technologies (name)
SELECT DISTINCT btrim(t) FROM projects, unnest(technologies) AS t
WHERE btrim(t) <> '';

INSERT INTO project_technology (project_id, technology_id)
SELECT DISTINCT p.id, tech.id
FROM projects p
CROSS JOIN LATERAL unnest(p.technologies) AS t
JOIN technologies tech ON tech.name = btrim(t);

ALTER TABLE projects DROP COLUMN technologies;
ALTER TABLE projects DROP COLUMN team_members;

ALTER TABLE technologies        ENABLE ROW LEVEL SECURITY;
ALTER TABLE project_technology  ENABLE ROW LEVEL SECURITY;

-- Technology names are public. Any signed-in person may add a new one.
CREATE POLICY technologies_select ON technologies FOR SELECT USING (true);
CREATE POLICY technologies_insert ON technologies FOR INSERT
  WITH CHECK ((SELECT app_user_id()) IS NOT NULL);

-- The pivot follows its project: visible when the project is visible,
-- writable only by the project's owner.
CREATE POLICY project_technology_select ON project_technology FOR SELECT
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_technology.project_id));
CREATE POLICY project_technology_write ON project_technology FOR ALL
  USING (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_technology.project_id
                 AND p.user_id = (SELECT app_user_id())))
  WITH CHECK (EXISTS (SELECT 1 FROM projects p WHERE p.id = project_technology.project_id
                 AND p.user_id = (SELECT app_user_id())));
SQL);

        $this->grantToAppRole();
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE projects ADD COLUMN technologies TEXT[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE projects ADD COLUMN team_members TEXT[] NOT NULL DEFAULT '{}'");
        DB::statement(<<<'SQL'
UPDATE projects p SET technologies = COALESCE((
  SELECT array_agg(t.name ORDER BY t.name) FROM project_technology pt
  JOIN technologies t ON t.id = pt.technology_id WHERE pt.project_id = p.id), '{}')
SQL);
        Schema::dropIfExists('project_technology');
        Schema::dropIfExists('technologies');
    }

    private function grantToAppRole(): void
    {
        DB::unprepared(<<<'SQL'
DO $$ BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'showcase_app') THEN
    GRANT SELECT, INSERT, UPDATE, DELETE ON technologies, project_technology TO showcase_app;
    GRANT USAGE, SELECT ON SEQUENCE technologies_id_seq TO showcase_app;
  END IF;
END $$;
SQL);
    }
};
