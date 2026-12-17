<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TeacherCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One-time codes that let a teacher register. Admin only. */
class TeacherCodeController extends Controller
{
    public function index(): JsonResponse
    {
        $codes = TeacherCode::with('usedBy:id,full_name')->latest('created_at')->get()->map(fn ($c) => [
            'id' => $c->id, 'code' => $c->code, 'label' => $c->label,
            'created_at' => $c->created_at, 'expires_at' => $c->expires_at, 'used_at' => $c->used_at,
            'used_by_name' => $c->usedBy?->full_name, 'state' => $c->state(),
        ]);

        return response()->json(['codes' => $codes])->header('Cache-Control', 'no-store');
    }

    /** Valid for 7 days, works once. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['label' => ['required', 'string', 'max:100']],
            ['label.*' => 'Enter who this code is for (up to 100 characters).']
        );

        $alphabet = str_split('ABCDEFGHJKLMNPQRSTUVWXYZ23456789');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = collect(range(1, 8))->map(fn () => $alphabet[random_int(0, count($alphabet) - 1)])->implode('');

            try {
                $row = TeacherCode::create([
                    'code' => $code, 'label' => trim($data['label']),
                    'created_by' => $request->user()->id, 'expires_at' => now()->addDays(7),
                ]);

                return response()->json(['message' => 'Teacher code created.', 'code' => $row->fresh()], 201);
            } catch (UniqueConstraintViolationException) {
                // The random code already exists, so try another one.
            }
        }

        return response()->json(['message' => 'Could not create a code. Please try again.'], 500);
    }

    public function destroy(int $id): JsonResponse
    {
        $deleted = TeacherCode::whereKey($id)->whereNull('used_at')->delete();

        abort_if($deleted === 0, 404, 'Code not found, or it was already used.');

        return response()->json(['message' => 'Code revoked.']);
    }
}
