<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Likes and saves. Only approved projects can be liked or saved. */
class InteractionController extends Controller
{
    public function saved(Request $request): JsonResponse
    {
        $projects = $request->user()->savedProjects()
            ->approved()
            ->forCards($request->user()->id)
            ->orderByDesc('project_saves.created_at')
            ->get();

        return response()->json(['projects' => ProjectResource::collection($projects)->resolve()]);
    }

    public function like(Request $request, int $id): JsonResponse
    {
        $project = Project::approved()->findOrFail($id);
        $project->likes()->syncWithoutDetaching([$request->user()->id]); // composite key: one like per user

        return response()->json(['liked' => true, 'like_count' => $project->likes()->count()]);
    }

    public function unlike(Request $request, int $id): JsonResponse
    {
        DB::table('project_likes')->where('user_id', $request->user()->id)->where('project_id', $id)->delete();

        return response()->json(['liked' => false, 'like_count' => DB::table('project_likes')->where('project_id', $id)->count()]);
    }

    public function save(Request $request, int $id): JsonResponse
    {
        Project::approved()->findOrFail($id);
        $request->user()->savedProjects()->syncWithoutDetaching([$id]);

        return response()->json(['saved' => true]);
    }

    public function unsave(Request $request, int $id): JsonResponse
    {
        $request->user()->savedProjects()->detach($id);

        return response()->json(['saved' => false]);
    }
}
