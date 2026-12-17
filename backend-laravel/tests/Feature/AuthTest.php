<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function studentPayload(array $override = []): array
    {
        return array_merge([
            'account_type' => 'student', 'full_name' => 'Juan Dela Cruz', 'email' => 'juan@example.com',
            'password' => 'password123', 'student_id' => '22-0001', 'year_level' => 3, 'section' => 'BSIT 3-1',
        ], $override);
    }

    public function test_a_student_can_register(): void
    {
        $this->postJson('/api/auth/register', $this->studentPayload())
            ->assertCreated()
            ->assertJsonPath('user.role', 'student');

        $this->assertDatabaseHas('users', ['email' => 'juan@example.com', 'role' => 'student']);
    }

    public function test_a_request_cannot_choose_its_own_role(): void
    {
        $this->postJson('/api/auth/register', $this->studentPayload(['role' => 'admin', 'status' => 'active']))
            ->assertCreated()->assertJsonPath('user.role', 'student');
    }

    public function test_registration_checks_the_input_and_saves_nothing_when_it_fails(): void
    {
        $this->postJson('/api/auth/register', $this->studentPayload(['email' => 'not-an-email', 'password' => 'short']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_duplicate_email_is_refused(): void
    {
        $this->makeUser('student', ['email' => 'juan@example.com']);

        $this->postJson('/api/auth/register', $this->studentPayload())
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_a_teacher_needs_a_valid_one_time_code(): void
    {
        $admin = $this->makeUser('admin');
        $this->dbAs('admin', $admin->id);
        DB::table('teacher_codes')->insert(['code' => 'ABCD2345', 'label' => 'Test', 'created_by' => $admin->id, 'expires_at' => now()->addDay()]);
        $this->dbAs(null);

        $teacher = ['account_type' => 'teacher', 'full_name' => 'Ms Reyes', 'email' => 'reyes@example.com', 'password' => 'password123'];

        $this->postJson('/api/auth/register', $teacher + ['teacher_code' => 'WRONG123'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'reyes@example.com']); // rolled back

        $this->postJson('/api/auth/register', $teacher + ['teacher_code' => 'ABCD2345'])
            ->assertCreated()->assertJsonPath('user.role', 'teacher');

        // The same code cannot be used twice.
        $this->postJson('/api/auth/register', array_merge($teacher, ['email' => 'other@example.com', 'teacher_code' => 'ABCD2345']))
            ->assertForbidden();
    }

    public function test_login_sets_an_http_only_cookie_and_me_works(): void
    {
        $user = $this->makeUser('student', ['email' => 'maria@example.com', 'student_id' => '22-0002']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'maria@example.com', 'password' => 'password123',
            'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-1',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $cookie = $response->getCookie('token', false);
        $this->assertTrue($cookie->isHttpOnly());          // JavaScript cannot read it
        $this->assertSame('strict', $cookie->getSameSite()); // only our own site sends it

        $this->withCredentials()->withUnencryptedCookie('token', $cookie->getValue())
            ->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', 'maria@example.com');
    }

    public function test_wrong_password_and_unknown_email_give_the_same_answer(): void
    {
        $this->makeUser('student', ['email' => 'maria@example.com']);
        $body = fn ($email) => ['email' => $email, 'password' => 'wrong-password', 'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-1'];

        $a = $this->postJson('/api/auth/login', $body('maria@example.com'))->assertUnauthorized();
        $b = $this->postJson('/api/auth/login', $body('nobody@example.com'))->assertUnauthorized();

        $this->assertSame($a->json('message'), $b->json('message'));
    }

    public function test_a_student_cannot_sign_in_with_the_wrong_section(): void
    {
        $this->makeUser('student', ['email' => 'maria@example.com']);

        $this->postJson('/api/auth/login', [
            'email' => 'maria@example.com', 'password' => 'password123',
            'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-2',
        ])->assertForbidden();
    }

    public function test_a_suspended_account_cannot_sign_in(): void
    {
        $this->dbAs('admin');
        \App\Models\User::factory()->suspended()->create(['email' => 'sus@example.com']);
        $this->dbAs(null);

        $this->postJson('/api/auth/login', [
            'email' => 'sus@example.com', 'password' => 'password123',
            'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-1',
        ])->assertForbidden();
    }

    public function test_the_admin_login_is_separate_from_the_student_login(): void
    {
        $this->makeUser('admin', ['email' => 'head@example.com']);
        $login = fn ($type) => $this->postJson('/api/auth/login', ['email' => 'head@example.com', 'password' => 'password123', 'account_type' => $type]);

        $login('student')->assertUnauthorized();
        $login('admin')->assertOk()->assertJsonPath('user.role', 'admin');
    }

    public function test_logout_kills_the_token(): void
    {
        $this->makeUser('student', ['email' => 'maria@example.com']);
        $token = $this->postJson('/api/auth/login', [
            'email' => 'maria@example.com', 'password' => 'password123',
            'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-1',
        ])->getCookie('token', false)->getValue();

        $this->withCredentials()->withUnencryptedCookie('token', $token)->postJson('/api/auth/logout')->assertOk();

        // Same token, now refused: its row is gone (Week 12).
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie('token', $token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_a_guest_is_refused(): void
    {
        $this->getJson('/api/projects')->assertUnauthorized();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_a_request_from_another_website_is_refused(): void
    {
        $this->postJson('/api/auth/login', [], ['Origin' => 'http://evil.example'])->assertForbidden();
    }

    public function test_too_many_wrong_passwords_give_429(): void
    {
        $this->makeUser('student', ['email' => 'maria@example.com']);
        $body = ['email' => 'maria@example.com', 'password' => 'nope-nope', 'account_type' => 'student', 'year_level' => 3, 'section' => 'BSIT 3-1'];

        foreach (range(1, 10) as $i) {
            $this->postJson('/api/auth/login', $body)->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', $body)->assertStatus(429);
    }
}
