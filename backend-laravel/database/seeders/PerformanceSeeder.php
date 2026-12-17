<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ~20,000 projects so EXPLAIN ANALYZE shows a real index effect.
 *     php artisan db:seed --class=PerformanceSeeder --database=pgsql_owner
 * It uses one set-based INSERT ... SELECT generate_series (fast, no PHP loop).
 */
class PerformanceSeeder extends Seeder
{
    public function run(): void
    {
        $owner = DB::table('users')->where('role', 'student')->value('id');
        abort_if(! $owner, 500, 'Run DatabaseSeeder first.');

        DB::statement("
            INSERT INTO projects (user_id, title, description, category, project_type, status, created_at, updated_at)
            SELECT ?, 'Perf project ' || g, 'Generated row ' || g,
                   (ARRAY['Web Development','Mobile App','AI/ML','Game','Other'])[1 + g % 5],
                   'Academic',
                   (ARRAY['approved','pending','rejected','pending','pending'])[1 + g % 5],
                   now() - (g || ' minutes')::interval, now()
            FROM generate_series(1, 20000) AS g", [$owner]);
        DB::statement('ANALYZE projects');
    }
}
