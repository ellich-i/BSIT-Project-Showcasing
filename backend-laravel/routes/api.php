<?php

use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InteractionController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectMediaController;
use App\Http\Controllers\Api\TeacherCodeController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| BSIT Project Showcase API  (every URL starts with /api)
|--------------------------------------------------------------------------
| Middleware order matters:
|   1. auth:sanctum  -> who is asking? (401 if nobody)
|   2. active        -> is the account still active?
|   3. db.user       -> tell PostgreSQL who it is, so Row Level Security works
*/

Route::get('/health', fn () => response()->json(['status' => 'ok']));

// ---------- Public ----------
Route::middleware('db.user')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/auth/login', [AuthController::class, 'login']);
});

// ---------- Signed in ----------
Route::middleware(['auth:sanctum', 'active', 'db.user', 'throttle:api'])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Student directory and own account
    Route::get('/users/students', [UserController::class, 'students']);
    Route::get('/users/students/{id}', [UserController::class, 'student'])->whereNumber('id');
    Route::get('/users/profile', [UserController::class, 'profile']);
    Route::get('/users/collaborators', [UserController::class, 'collaborators']);
    Route::put('/users/profile', [UserController::class, 'updateProfile']);
    // POST (not PUT) because PHP cannot read a file upload sent with PUT.
    Route::post('/users/avatar', [UserController::class, 'updateAvatar']);
    Route::put('/users/password', [UserController::class, 'updatePassword'])->middleware('throttle:account');
    Route::put('/users/account', [UserController::class, 'updateAccount'])->middleware('throttle:account');
    Route::delete('/users/account', [UserController::class, 'destroyAccount'])->middleware('throttle:account');

    // Projects. Fixed words come BEFORE /{id}, so "mine" is never read as an id.
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::get('/projects/mine', [ProjectController::class, 'mine']);
    Route::get('/projects/saved', [InteractionController::class, 'saved']);
    Route::post('/projects', [ProjectController::class, 'store']);

    // Teachers and admins review projects
    Route::middleware('role:admin,teacher')->group(function () {
        Route::get('/projects/admin/all', [ProjectController::class, 'adminIndex']);
        Route::patch('/projects/admin/{id}/status', [ProjectController::class, 'setStatus'])->whereNumber('id');
    });
    Route::delete('/projects/admin/{id}', [ProjectController::class, 'destroy'])->whereNumber('id')->middleware('role:admin');

    // Media files of a project
    Route::patch('/projects/media/{mediaId}', [ProjectMediaController::class, 'updateCaption'])->whereNumber('mediaId');
    Route::delete('/projects/media/{mediaId}', [ProjectMediaController::class, 'destroy'])->whereNumber('mediaId');

    Route::get('/projects/{id}', [ProjectController::class, 'show'])->whereNumber('id');
    // POST is accepted for edits too: the front end sends _method=PATCH with a file upload.
    Route::match(['patch', 'post'], '/projects/{id}', [ProjectController::class, 'update'])->whereNumber('id');
    Route::delete('/projects/{id}', [ProjectController::class, 'destroy'])->whereNumber('id');
    Route::delete('/projects/{id}/contributors/me', [ProjectController::class, 'removeMyCredit'])->whereNumber('id');
    Route::post('/projects/{id}/media', [ProjectMediaController::class, 'store'])->whereNumber('id');

    Route::post('/projects/{id}/like', [InteractionController::class, 'like'])->whereNumber('id');
    Route::delete('/projects/{id}/like', [InteractionController::class, 'unlike'])->whereNumber('id');
    Route::post('/projects/{id}/save', [InteractionController::class, 'save'])->whereNumber('id');
    Route::delete('/projects/{id}/save', [InteractionController::class, 'unsave'])->whereNumber('id');

    // Administrators only (the paths match what the React admin dashboard calls)
    Route::middleware('role:admin')->prefix('users/admin')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::patch('/users/{id}/status', [AdminUserController::class, 'setStatus'])->whereNumber('id');
        Route::patch('/users/{id}/role', [AdminUserController::class, 'setRole'])->whereNumber('id');
        Route::post('/users/{id}/reset-password', [AdminUserController::class, 'resetPassword'])->whereNumber('id');
        Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->whereNumber('id');

        Route::get('/teacher-codes', [TeacherCodeController::class, 'index']);
        Route::post('/teacher-codes', [TeacherCodeController::class, 'store']);
        Route::delete('/teacher-codes/{id}', [TeacherCodeController::class, 'destroy'])->whereNumber('id');
    });
});
