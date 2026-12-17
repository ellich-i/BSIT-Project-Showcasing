<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Models\User;
use PHPUnit\Framework\TestCase;

/** Pure unit tests: no database, no framework. */
class ModelRulesTest extends TestCase
{
    public function test_only_teachers_and_admins_are_reviewers(): void
    {
        foreach (['teacher' => true, 'admin' => true, 'student' => false] as $role => $expected) {
            $this->assertSame($expected, (new User(['full_name' => 'x']))->forceFill(['role' => $role])->isReviewer());
        }
    }

    public function test_role_and_status_are_not_mass_assignable(): void
    {
        $this->assertNotContains('role', (new User)->getFillable());
        $this->assertNotContains('status', (new Project)->getFillable());
        $this->assertNotContains('user_id', (new Project)->getFillable());
    }

    public function test_allowed_categories_are_defined(): void
    {
        $this->assertNotEmpty(Project::CATEGORIES);
        $this->assertContains('Web Development', Project::CATEGORIES);
    }
}
