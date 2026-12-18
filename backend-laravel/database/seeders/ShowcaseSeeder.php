<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Five sample projects for screenshots and the defense.
 * Safe to run many times (it never makes duplicates).
 *     php artisan db:seed --class=ShowcaseSeeder --database=pgsql_owner
 * Sample account password: password123
 */
class ShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        // One student owns all samples (created only if missing).
        $owner = User::unguarded(fn () => User::firstOrCreate(
            ['email' => 'sample.student@showcase.test'],
            ['full_name' => 'Sample Student', 'password' => Hash::make('password123'), 'role' => 'student',
             'status' => 'active', 'student_id' => '22-9999', 'year_level' => 4, 'section' => 'BSIT 4-1']));

        $samples = [
            ['Fractured Hours: A Psychological Thriller Visual Novel', 'Game Development', 'personal',
                'A branching visual novel with an unreliable narrator, hidden choice tracking, and three endings that depend on the player\'s sanity meter.',
                ['Ren\'Py', 'Python', 'Aseprite', 'Audacity']],
            ['Gigline: A Mobile Platform Connecting Local Artists to Nearby Gigs', 'Mobile Application', 'capstone',
                'Local musicians, painters, and performers create profiles, browse nearby gig postings, and apply directly. Venues post openings and rate artists.',
                ['React Native', 'Laravel', 'PostgreSQL', 'Google Maps API']],
            ['PixelPin: An Arduino-Powered Hair Clip with a Customizable LED Display', 'IoT / Embedded', 'personal',
                'A wearable hair clip that shows custom pixel art, scrolling text, and animations, changed from a phone through Bluetooth. Prototype stage.',
                ['Arduino', 'C++', 'WS2812B', 'Bluetooth']],
            ['PantryPal: AI Recipe Suggestions from Photos of Your Ingredients', 'AI / Machine Learning', 'course_project',
                'Upload a photo of your ingredients. The system detects them and suggests Filipino and international recipes you can cook right now.',
                ['Laravel', 'React', 'Image Classification', 'PostgreSQL']],
            ['A Hash-Chained Credential Verification System for Academic Records Using Role-Based Access Control and Row-Level Security', 'Cybersecurity', 'capstone',
                'A tamper-evident record system where each academic record is linked by SHA-256 hashes, so unauthorized changes are detectable. Access is limited by role at the database level.',
                ['Laravel', 'PostgreSQL', 'SHA-256', 'React']],
        ];

        foreach ($samples as [$title, $category, $type, $description, $techs]) {
            $project = Project::unguarded(fn () => Project::firstOrCreate(
                ['title' => $title],
                ['user_id' => $owner->id, 'description' => $description, 'category' => $category,
                 'project_type' => $type, 'status' => 'approved']));
            $project->syncTechnologies($techs);
        }
    }
}
