<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    /** Approved projects. Optional filter: ?author=students or ?author=teachers */
    public function index(Request $request): JsonResponse
    {
        $projects = Project::approved()
            ->byAuthorType($request->query('author'))
            ->forCards($request->user()->id)   // owner + technologies + counts in a few queries
            ->latest()
            ->limit(min((int) $request->query('limit', 200), 200))   // cap the response size
            ->get();

        return response()->json(['projects' => ProjectResource::collection($projects)->resolve()]);
    }

    /** The signed-in user's own submissions, including pending and rejected. */
    public function mine(Request $request): JsonResponse
    {
        $projects = $request->user()->projects()
            ->with(['technologies:id,name', 'contributors:id,full_name,role'])
            ->latest()
            ->get();

        return response()->json(['projects' => ProjectResource::collection($projects)->resolve()]);
    }

    /** One project with its media and contributors. Counts one view per visitor. */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        // Row Level Security already hides other people's pending projects.
        $project = Project::findOrFail($id);
        Gate::authorize('view', $project);

        $isOwner = $project->user_id === $user->id;

        // One row per user: each person is counted once (unique visitors).
        if ($project->status === 'approved' && ! $isOwner) {
            DB::table('project_views')->upsert(
                [['user_id' => $user->id, 'project_id' => $project->id,
                    'first_viewed_at' => now(), 'last_viewed_at' => now()]],
                ['user_id', 'project_id'],
                ['last_viewed_at']
            );
        }

        $project = Project::forCards($user->id)
            ->with(['owner:id,full_name,email,role,year_level,section,avatar_url', 'media', 'contributors:id,full_name,role'])
            ->findOrFail($id);

        // Only the owner and admins see the owner's email.
        $project->show_email = $isOwner || $user->isAdmin();

        return response()->json(['project' => (new ProjectResource($project))->resolve()]);
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        Gate::authorize('create', Project::class);

        $user = $request->user();
        $contributors = $request->contributorIds(null, $user->id);

        if ($contributors === null) {
            return response()->json(['message' => 'One or more collaborators are not available.'], 422);
        }

        $project = DB::transaction(function () use ($request, $user, $contributors) {
            $data = $request->safe()->only(['title', 'description', 'category', 'project_type', 'project_url', 'github_url']);

            if ($request->hasFile('cover_image')) {
                $data['cover_image'] = Uploads::store($request->file('cover_image'), 'projects');
            }

            // user_id comes from the logged-in user through the relationship, never from the request.
            $project = $user->projects()->create($data);
            $project->syncTechnologies($request->validated('technologies', []));
            $project->contributors()->sync($contributors);

            return $project;
        });

        return response()->json([
            'message' => 'Project submitted. It is waiting for approval.',
            'project' => (new ProjectResource($project->fresh()))->resolve(),
        ], 201);
    }

    /** Only the owner can edit a project. */
    public function update(ProjectRequest $request, int $id): JsonResponse
    {
        $project = Project::findOrFail($id);
        Gate::authorize('update', $project);

        $contributors = null;
        if ($request->has('contributor_ids')) {
            $contributors = $request->contributorIds($project, $project->user_id);

            if ($contributors === null) {
                return response()->json(['message' => 'One or more collaborators are not available.'], 422);
            }
        }

        $oldCover = $project->cover_image;

        DB::transaction(function () use ($request, $project, $contributors) {
            $project->fill($request->safe()->only(['title', 'description', 'category', 'project_type', 'project_url', 'github_url']));

            if ($request->hasFile('cover_image')) {
                $project->cover_image = Uploads::store($request->file('cover_image'), 'projects');
            }

            // Editing a REJECTED project sends it back to review.
            if ($project->status === 'rejected') {
                $project->status = 'pending';
                $project->rejection_reason = null;
            }

            $project->save();
            $project->syncTechnologies($request->validated('technologies', []));

            if ($contributors !== null) {
                $project->contributors()->sync($contributors);
            }
        });

        // The new image replaced the old one, so remove the old file last.
        if ($request->hasFile('cover_image')) {
            Uploads::delete($oldCover);
        }

        return response()->json([
            'message' => 'Project updated.',
            'project' => (new ProjectResource($project->fresh()))->resolve(),
        ]);
    }

    /** Owner or admin. The database row goes first, then the files. */
    public function destroy(int $id): JsonResponse
    {
        $project = Project::with('media')->findOrFail($id);
        Gate::authorize('delete', $project);

        $files = $project->media->where('media_type', '!=', 'link')->pluck('url')->push($project->cover_image);

        $project->delete();
        $files->each(fn ($url) => Uploads::delete($url));

        return response()->json(['message' => 'Project deleted successfully.']);
    }

    /** A credited person removes their own credit. */
    public function removeMyCredit(Request $request, int $id): JsonResponse
    {
        DB::table('project_contributors')
            ->where('project_id', $id)
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['message' => 'Your credit was removed.']);
    }

    // ---------------- Reviewers (admin + teacher) ----------------

    public function adminIndex(): JsonResponse
    {
        $projects = Project::with(['owner:id,full_name,email,role', 'technologies:id,name'])->latest()->get();
        $projects->each(fn ($p) => $p->show_email = true);

        return response()->json(['projects' => ProjectResource::collection($projects)->resolve()]);
    }

    public function setStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,pending'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'status.in' => 'Status must be approved, rejected, or pending.',
            'reason.max' => 'The reason must be 500 characters or fewer.',
        ]);

        $reason = trim($data['reason'] ?? '');

        if ($data['status'] === 'rejected' && $reason === '') {
            return response()->json(['message' => 'Please give a reason for rejecting this project.'], 422);
        }

        $project = Project::findOrFail($id);
        Gate::authorize('review', $project);

        // status is not mass assignable, so it is set on purpose, one field at a time.
        $project->status = $data['status'];
        $project->rejection_reason = $data['status'] === 'rejected' ? $reason : null;
        $project->save();

        return response()->json([
            'message' => "Project {$data['status']}.",
            'project' => (new ProjectResource($project))->resolve(),
        ]);
    }
}
