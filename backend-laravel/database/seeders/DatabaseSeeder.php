<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Small demo data for the defense.   php artisan db:seed
 * Run it with the OWNER connection (RLS would block an anonymous seeder):
 *     php artisan db:seed --database=pgsql_owner
 * Demo password for every account: password123
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password123');

        // Same insert style as the app, but one account per role.
        $admin = User::unguarded(fn () => User::firstOrCreate(['email' => 'admin@showcase.test'],
            ['full_name' => 'Site Admin', 'password' => $password, 'role' => 'admin', 'status' => 'active']));
        $teacher = User::unguarded(fn () => User::firstOrCreate(['email' => 'teacher@showcase.test'],
            ['full_name' => 'Ms. Reyes', 'password' => $password, 'role' => 'teacher', 'status' => 'active']));

        $students = collect(range(1, 5))->map(fn ($i) => User::unguarded(fn () => User::firstOrCreate(
            ['email' => "student{$i}@showcase.test"],
            ['full_name' => "Demo Student {$i}", 'password' => $password, 'role' => 'student', 'status' => 'active',
             'student_id' => sprintf('22-%04d', $i), 'year_level' => 3, 'section' => 'BSIT 3-1'])));

        foreach ($students as $i => $student) {
            foreach (['approved', 'pending'] as $status) {
                $project = Project::unguarded(fn () => Project::firstOrCreate(
                    ['title' => "Demo project {$i} ({$status})"],
                    ['user_id' => $student->id, 'description' => 'Sample project for the defense.',
                     'category' => Project::CATEGORIES[$i % count(Project::CATEGORIES)],
                     'project_type' => Project::PROJECT_TYPES[0], 'status' => $status]));
                $project->syncTechnologies(['Laravel', 'React', 'PostgreSQL']);
            }
        }

        DB::table('teacher_codes')->updateOrInsert(['code' => 'DEMO2345'],
            ['label' => 'Demo code', 'created_by' => $admin->id, 'expires_at' => now()->addDays(7)]);
    }
}
