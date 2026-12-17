<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    // Same message for "no such account" and "wrong password", so an attacker
    // cannot test which emails are registered (Week 12).
    private const BAD_CREDENTIALS = 'Invalid credentials or password.';

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $isTeacher = $data['account_type'] === 'teacher';

        $user = DB::transaction(function () use ($data, $isTeacher) {
            // Mass assignment: role is set here, never copied from the request.
            $user = new User(collect($data)->only(
                ['full_name', 'email', 'password', 'student_id', 'year_level', 'section']
            )->all());
            $user->role = $isTeacher ? 'teacher' : 'student';
            $user->save();

            if ($isTeacher) {
                // One atomic step in the database: claim an unused, unexpired code.
                $redeemed = DB::selectOne('SELECT redeem_teacher_code(?, ?) AS ok', [$data['teacher_code'], $user->id]);

                abort_unless($redeemed->ok, 403, 'Invalid or expired teacher access code.'); // rolls back the user
            }

            return $user;
        });

        return response()->json([
            'message' => 'Registration successful.',
            'user' => $user->fresh()->toSessionArray(),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = $data['account_type'];
        $identifier = trim($data['email']);

        // Only WRONG logins are counted: 10 per 15 minutes (admins: 5 per 30).
        [$max, $window] = $type === 'admin' ? [5, 1800] : [10, 900];
        $key = 'login:'.($type === 'admin' ? 'admin' : 'user').'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return response()->json(['message' => "Too many failed sign-in attempts. Please try again in {$minutes} minutes."], 429);
        }

        // Students may sign in with their Student ID instead of an email.
        $byStudentId = $type === 'student' && ! str_contains($identifier, '@');

        $user = $byStudentId
            ? User::where('role', 'student')->where('student_id', strtoupper($identifier))->first()
            : User::where('email', strtolower($identifier))->first();

        // Always run one password check, so a missing account takes the same time.
        $ok = Hash::check($data['password'], $user->password ?? Hash::make('not-a-real-password'));

        if (! $user || ! $ok || ($user->role === 'admin') !== ($type === 'admin')) {
            return $this->failedLogin($key, $window);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'This account is suspended. Please contact your administrator.'], 403);
        }

        if ($type === 'teacher' && $user->role !== 'teacher') {
            return response()->json(['message' => 'This is not a teacher account. Choose BSIT Student instead.'], 403);
        }

        if ($type === 'student') {
            if ($user->role !== 'student') {
                return response()->json(['message' => 'This is not a student account. Choose Teacher instead.'], 403);
            }
            if ($user->year_level && (int) $request->input('year_level') !== $user->year_level) {
                return response()->json(['message' => 'Year level does not match this account.'], 403);
            }
            if ($user->section && $request->input('section') !== $user->section) {
                return response()->json(['message' => 'Section does not match this account.'], 403);
            }
        }

        RateLimiter::clear($key);

        // Admins get a shorter session (2 hours) than everyone else (24 hours).
        $minutes = $user->role === 'admin' ? 120 : 1440;
        $token = $user->createToken('web', ['*'], now()->addMinutes($minutes))->plainTextToken;

        return response()
            ->json(['user' => $user->toSessionArray()])
            ->withCookie($this->tokenCookie($token, $minutes));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->toSessionArray()]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Deleting the row kills the token at once (Week 12).
        $request->user('sanctum')?->currentAccessToken()?->delete();

        return response()
            ->json(['message' => 'Logout successful.'])
            ->withCookie(cookie()->forget('token'));
    }

    /** Only wrong passwords count toward the limit, like the old skipSuccessfulRequests. */
    private function failedLogin(string $key, int $window): JsonResponse
    {
        RateLimiter::hit($key, $window);

        return response()->json(['message' => self::BAD_CREDENTIALS], 401);
    }

    private function tokenCookie(string $token, int $minutes)
    {
        // httpOnly: JavaScript cannot read it. SameSite=Strict: only our site sends it.
        return cookie('token', $token, $minutes, '/', null, config('app.env') === 'production', true, false, 'strict');
    }
}
