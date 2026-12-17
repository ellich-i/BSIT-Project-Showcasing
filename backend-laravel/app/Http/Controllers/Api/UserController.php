<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** The signed-in person's own account, plus the student directory. */
class UserController extends Controller
{
    /** All active students. Two queries in total, however many students there are. */
    public function students(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $students = User::query()
            ->where('role', 'student')->where('status', 'active')
            ->where('full_name', 'ilike', '%'.$search.'%')      // bound value, so no SQL injection
            ->withCount(['projects as project_count' => fn ($q) => $q->where('status', 'approved')])
            ->orderBy('full_name')
            ->get();

        $skills = $this->skillsFor($students->pluck('id'));

        return response()->json(['students' => $students->map(fn ($s) => $this->studentCard($s, $skills))->values()])
            ->header('Cache-Control', 'no-store');
    }

    public function student(int $id): JsonResponse
    {
        $student = User::where('role', 'student')->where('status', 'active')
            ->withCount(['projects as project_count' => fn ($q) => $q->where('status', 'approved')])
            ->findOrFail($id);

        $projects = Project::approved()->where('user_id', $id)
            ->with(['owner:id,full_name,avatar_url,role,year_level,section', 'technologies:id,name'])
            ->withCount('views as views')
            ->latest()->get();

        return response()->json([
            'student' => $this->studentCard($student, $this->skillsFor(collect([$id]))),
            'projects' => ProjectResource::collection($projects)->resolve(),
        ])->header('Cache-Control', 'no-store');
    }

    public function profile(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->toSessionArray()]);
    }

    public function collaborators(Request $request): JsonResponse
    {
        $users = User::availableForCredit()->where('id', '!=', $request->user()->id)
            ->orderBy('role')->orderBy('full_name')->get(['id', 'full_name', 'role']);

        return response()->json(['users' => $users])->header('Cache-Control', 'no-store');
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'bio' => ['nullable', 'string', 'max:300'],
        ], ['full_name.required' => 'Enter a valid full name.', 'bio.max' => 'Bio must be 300 characters or fewer.']);

        $user = $request->user();
        $user->update(['full_name' => trim($data['full_name']), 'bio' => trim($data['bio'] ?? '') ?: null]);

        return response()->json(['message' => 'Profile updated.', 'user' => $user->toSessionArray()]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate(
            ['avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            ['avatar.required' => 'Choose an image first.', 'avatar.mimes' => 'Only JPG, PNG, and WebP images are allowed.']
        );

        $user = $request->user();
        $old = $user->avatar_url;

        // Store the new file first, save its path, and only then delete the old file.
        $user->update(['avatar_url' => Uploads::store($request->file('avatar'), 'avatars')]);
        Uploads::delete($old);

        return response()->json(['message' => 'Profile picture updated.', 'user' => $user->toSessionArray()]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:72'],
        ], ['new_password.*' => 'New password must be at least 8 characters and no more than 72 bytes.']);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->update(['password' => $data['new_password']]); // hashed by the model cast

        return response()->json(['message' => 'Password changed successfully.']);
    }

    /** Edit your own login details (email, and for students: ID, year and section). */
    public function updateAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        $isStudent = $user->role === 'student';
        $year = (int) $request->input('year_level');

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'student_id' => strtoupper(trim((string) $request->input('student_id'))),
        ]);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'student_id' => $isStudent
                ? ['required', 'regex:/^[A-Z0-9-]{1,30}$/', Rule::unique('users', 'student_id')->ignore($user->id)]
                : ['nullable'],
            'year_level' => $isStudent ? ['required', 'integer', 'between:1,4'] : ['nullable'],
            'section' => $isStudent ? ['required', 'regex:/^BSIT '.$year.'-[1-9]$/'] : ['nullable'],
            'current_password' => ['required', 'string'],
        ], [
            'email.unique' => 'Email is already registered.',
            'student_id.unique' => 'Student ID is already registered.',
            'student_id.regex' => 'Enter a valid Student ID.',
            'section.regex' => 'Choose a valid year level and section (example: BSIT 3-1).',
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->update($isStudent
            ? collect($data)->only(['email', 'student_id', 'year_level', 'section'])->all()
            : ['email' => $data['email']]);

        return response()->json(['message' => 'Account details updated.', 'user' => $user->fresh()->toSessionArray()]);
    }

    public function destroyAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        // The last active administrator cannot be deleted.
        $otherAdmin = User::where('role', 'admin')->where('status', 'active')->where('id', '!=', $user->id)->exists();

        if ($user->role === 'admin' && ! $otherAdmin) {
            return response()->json(['message' => 'You are the only administrator. Make another admin first.'], 422);
        }

        // Projects are kept: the database sets projects.user_id to NULL ("Former member").
        $avatar = $user->avatar_url;
        $user->tokens()->delete();
        $user->delete();
        Uploads::delete($avatar);

        return response()->json(['message' => 'Your account was deleted.'])->withCookie(cookie()->forget('token'));
    }

    // -------- helpers --------

    /** Distinct technology names used on each user's approved projects: one query. */
    private function skillsFor($userIds)
    {
        return DB::table('project_technology as pt')
            ->join('projects as p', 'p.id', '=', 'pt.project_id')
            ->join('technologies as t', 't.id', '=', 'pt.technology_id')
            ->whereIn('p.user_id', $userIds)->where('p.status', 'approved')
            ->select('p.user_id', 't.name')->distinct()->orderBy('t.name')
            ->get()->groupBy('user_id');
    }

    private function studentCard(User $s, $skills): array
    {
        return [
            'id' => $s->id, 'full_name' => $s->full_name, 'avatar_url' => $s->avatar_url, 'bio' => $s->bio,
            'year_level' => $s->year_level, 'section' => $s->section,
            'project_count' => (int) $s->project_count,
            'skills' => ($skills[$s->id] ?? collect())->pluck('name')->values(),
        ];
    }
}
