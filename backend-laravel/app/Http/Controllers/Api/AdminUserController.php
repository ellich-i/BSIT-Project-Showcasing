<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TeacherCode;
use App\Models\User;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Administrator tools. Every route here sits behind role:admin. */
class AdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::latest()->get(['id', 'full_name', 'email', 'role', 'status', 'avatar_url', 'bio', 'created_at']);

        return response()->json(['users' => $users]);
    }

    public function setStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,suspended']], ['status.*' => 'Invalid request.']);
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot change your own account.'], 422);
        }
        if ($user->role === 'admin') {
            return response()->json(['message' => 'Administrator accounts cannot be suspended.'], 422);
        }

        $user->status = $data['status'];
        $user->save();

        if ($data['status'] === 'suspended') {
            $user->tokens()->delete(); // sign them out everywhere
        }

        return response()->json([
            'message' => $data['status'] === 'suspended' ? 'Account suspended.' : 'Account reactivated.',
            'user' => $user->only(['id', 'full_name', 'email', 'role', 'status']),
        ]);
    }

    public function setRole(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['role' => ['required', 'in:teacher,admin']], ['role.*' => 'Invalid request.']);
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot change your own role.'], 422);
        }
        if ($user->role === 'student') {
            return response()->json(['message' => 'Only teachers can be made administrators.'], 422);
        }
        if ($data['role'] === 'admin' && $user->status !== 'active') {
            return response()->json(['message' => 'Reactivate this account before making it an administrator.'], 422);
        }

        $user->role = $data['role'];
        $user->save();
        $user->tokens()->delete(); // their old token still carries the old role, so sign them in again

        return response()->json([
            'message' => $data['role'] === 'admin' ? 'Account is now an administrator.' : 'Account is now a teacher.',
            'user' => $user->only(['id', 'full_name', 'email', 'role', 'status']),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }
        if ($user->role === 'admin') {
            return response()->json(['message' => 'Administrator accounts cannot be deleted.'], 422);
        }

        $avatar = $user->avatar_url;
        $user->tokens()->delete();
        $user->delete(); // projects.user_id becomes NULL, so projects stay as "Former member"
        Uploads::delete($avatar);

        return response()->json(['message' => 'Account deleted. Their projects were kept as "Former member".']);
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Use Settings to change your own password.'], 422);
        }
        if ($user->role === 'admin') {
            return response()->json(['message' => 'Administrator passwords cannot be reset here.'], 422);
        }

        // Letters and digits that are easy to read (no 0/O, 1/l/I).
        $alphabet = str_split('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789');
        $temporary = collect(range(1, 12))->map(fn () => $alphabet[random_int(0, count($alphabet) - 1)])->implode('');

        $user->update(['password' => $temporary]);
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Temporary password created. Share it with the user privately.',
            'temporary_password' => $temporary,
        ])->header('Cache-Control', 'no-store');
    }
}
