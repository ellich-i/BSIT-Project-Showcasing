<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Talks to PostgreSQL directly, so only the database policies decide. */
class RowLevelSecurityTest extends TestCase
{
    private function rows(string $sql): int
    {
        return (int) DB::selectOne($sql)->c;
    }

    public function test_visibility_matrix_for_projects(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser(); $admin = $this->makeUser('admin');
        $this->makeProject($a, [], true);
        $this->makeProject($a);               // a's pending

        $q = 'SELECT count(*) c FROM projects';

        $this->dbAs(null);                         $this->assertSame(1, $this->rows($q)); // visitor: approved only
        $this->dbAs('student', $b->id);            $this->assertSame(1, $this->rows($q)); // other user: approved only
        $this->dbAs('student', $a->id);            $this->assertSame(2, $this->rows($q)); // owner sees pending too
        $this->dbAs('admin', $admin->id);          $this->assertSame(2, $this->rows($q)); // admin sees all
    }

    public function test_students_cannot_see_teacher_codes(): void
    {
        $admin = $this->makeUser('admin');
        $this->dbAs('admin', $admin->id);
        DB::table('teacher_codes')->insert(['code' => 'ZZZZ2345', 'label' => 'x', 'created_by' => $admin->id, 'expires_at' => now()->addDay()]);

        $this->dbAs('student', $this->makeUser()->id);
        $this->assertSame(0, $this->rows('SELECT count(*) c FROM teacher_codes'));
    }

    public function test_cannot_insert_a_like_for_another_user(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser();
        $project = $this->makeProject($a, [], true);

        $this->dbAs('student', $b->id);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('project_likes')->insert(['project_id' => $project->id, 'user_id' => $a->id]);
    }
}
