<?php

namespace Tests;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

/**
 * The tests connect as the SAME restricted database role as the real app
 * ("showcase_app", which cannot bypass Row Level Security), so every request
 * in these tests is checked by the real RLS policies too.
 *
 * DatabaseTransactions wraps each test in a transaction that is rolled back,
 * so tests never leave data behind. The test database must be migrated once:
 *     php artisan migrate --database=pgsql_owner --env=testing
 */
abstract class TestCase extends BaseTestCase
{
    use DatabaseTransactions;

    /** Pretend to be this database user (or nobody) while preparing test data. */
    protected function dbAs(?string $role, ?int $userId = null): void
    {
        DB::select('SELECT set_config(?, ?, true), set_config(?, ?, true)',
            ['app.role', $role ?? '', 'app.user_id', $userId ? (string) $userId : '']);
    }

    protected function makeUser(string $role = 'student', array $attributes = []): User
    {
        $this->dbAs('admin');   // only an admin may insert any role
        $user = User::factory()->role($role)->create($attributes);
        $this->dbAs(null);

        return $user->fresh();
    }

    protected function makeProject(User $owner, array $attributes = [], bool $approved = false): Project
    {
        $this->dbAs($owner->role, $owner->id);
        $factory = Project::factory();
        $factory = $approved ? $factory->approved() : $factory;
        $project = $factory->for($owner, 'owner')->create($attributes);
        $project = $project->fresh();   // reload while still acting as the owner (RLS hides pending rows from others)
        $this->dbAs(null);

        return $project;
    }
}
