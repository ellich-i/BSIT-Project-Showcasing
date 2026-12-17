<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    private function payload(array $o = []): array
    {
        return array_merge([
            'title' => 'Library System', 'description' => 'Tracks borrowed books.',
            'category' => 'Web Development', 'technologies' => ['Laravel', 'React'],
        ], $o);
    }

    private function as($user): static
    {
        Sanctum::actingAs($user, ['*']);
        return $this;
    }

    public function test_a_new_project_starts_as_pending_and_ignores_forged_fields(): void
    {
        $student = $this->makeUser();
        $other = $this->makeUser();

        $this->as($student)->postJson('/api/projects', $this->payload(['status' => 'approved', 'user_id' => $other->id]))
            ->assertCreated();

        $this->assertDatabaseHas('projects', ['title' => 'Library System', 'status' => 'pending', 'user_id' => $student->id]);
    }

    public function test_validation_rejects_bad_links_and_non_images(): void
    {
        $student = $this->makeUser();
        Storage::fake('public');

        $this->as($student)->postJson('/api/projects', $this->payload(['project_url' => 'javascript:alert(1)']))
            ->assertUnprocessable()->assertJsonValidationErrors(['project_url']);

        $this->as($student)->post('/api/projects', $this->payload([
            'cover_image' => UploadedFile::fake()->create('evil.php', 10, 'text/x-php'),
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['cover_image']);
    }

    public function test_an_admin_cannot_post_a_project(): void
    {
        $this->as($this->makeUser('admin'))->postJson('/api/projects', $this->payload())->assertForbidden();
    }

    public function test_gallery_only_shows_approved_projects(): void
    {
        $owner = $this->makeUser();
        $this->makeProject($owner, ['title' => 'Hidden one']);
        $this->makeProject($owner, ['title' => 'Visible one'], true);

        $titles = collect($this->as($this->makeUser())->getJson('/api/projects')->assertOk()->json('projects'))->pluck('title');
        $this->assertTrue($titles->contains('Visible one'));
        $this->assertFalse($titles->contains('Hidden one'));
    }

    public function test_another_users_pending_project_is_invisible(): void
    {
        $project = $this->makeProject($this->makeUser());

        $this->as($this->makeUser())->getJson("/api/projects/{$project->id}")->assertNotFound();
        $this->as($project->owner)->getJson("/api/projects/{$project->id}")->assertOk();
    }

    public function test_only_the_owner_can_edit(): void
    {
        $project = $this->makeProject($this->makeUser(), [], true);

        $this->as($this->makeUser())->patchJson("/api/projects/{$project->id}", $this->payload())->assertStatus(403);
        $this->as($project->owner)->patchJson("/api/projects/{$project->id}", $this->payload(['title' => 'Renamed']))->assertOk();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'title' => 'Renamed']);
    }

    public function test_a_teacher_approves_and_a_reject_needs_a_reason(): void
    {
        $project = $this->makeProject($this->makeUser());
        $teacher = $this->makeUser('teacher');

        $this->as($teacher)->patchJson("/api/projects/admin/{$project->id}/status", ['status' => 'rejected'])->assertUnprocessable();
        $this->as($teacher)->patchJson("/api/projects/admin/{$project->id}/status", ['status' => 'approved'])->assertOk();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'approved']);
    }

    public function test_a_student_cannot_review(): void
    {
        $project = $this->makeProject($this->makeUser());
        $this->as($this->makeUser())->patchJson("/api/projects/admin/{$project->id}/status", ['status' => 'approved'])->assertForbidden();
    }

    public function test_owner_can_delete_and_others_cannot(): void
    {
        $project = $this->makeProject($this->makeUser(), [], true);

        $this->as($this->makeUser())->deleteJson("/api/projects/{$project->id}")->assertStatus(403);
        $this->as($project->owner)->deleteJson("/api/projects/{$project->id}")->assertOk();
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_gallery_query_count_does_not_grow_with_more_projects(): void
    {
        $owner = $this->makeUser();
        $this->makeProject($owner, [], true);
        $viewer = $this->makeUser();
        Sanctum::actingAs($viewer, ['*']);
        DB::enableQueryLog();
        $this->getJson('/api/projects')->assertOk();
        $small = count(DB::getQueryLog());

        foreach (range(1, 8) as $i) { $this->makeProject($owner, [], true); }
        DB::flushQueryLog();
        $this->getJson('/api/projects')->assertOk();

        $this->assertSame($small, count(DB::getQueryLog()), 'N+1 detected');
    }
}
