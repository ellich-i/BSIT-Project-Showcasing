<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Decides exactly which fields leave the API (Week 12): we never return a raw
 * model. Relations and counts appear only when the controller already loaded
 * them, so this class can never cause a hidden N+1 query.
 *
 * The JSON keys match what the React front end already expects.
 */
class ProjectResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $project = $this->resource;
        $has = fn (string $attribute) => array_key_exists($attribute, $project->getAttributes());
        $owner = $project->relationLoaded('owner');

        return [
            'id' => $project->id,
            'user_id' => $project->user_id,
            'title' => $project->title,
            'description' => $project->description,
            'category' => $project->category,
            'project_type' => $project->project_type,
            'technologies' => $project->relationLoaded('technologies')
                ? $project->technologies->pluck('name')->values() : [],
            'team_members' => $project->relationLoaded('contributors')
                ? $project->contributors->pluck('full_name')->values() : [],
            'cover_image' => $project->cover_image,
            'project_url' => $project->project_url,
            'github_url' => $project->github_url,
            'status' => $project->status,
            'rejection_reason' => $project->rejection_reason,
            'created_at' => $project->created_at?->toIso8601String(),

            'student_name' => $this->when($owner, fn () => $project->owner?->full_name),
            'student_avatar' => $this->when($owner, fn () => $project->owner?->avatar_url),
            'author_role' => $this->when($owner, fn () => $project->owner?->role),
            'year_level' => $this->when($owner, fn () => $project->owner?->year_level),
            'section' => $this->when($owner, fn () => $project->owner?->section),
            'student_email' => $this->when($project->relationLoaded('owner') && isset($project->show_email) && $project->show_email,
                fn () => $project->owner?->email),

            'like_count' => $this->when($has('like_count'), fn () => (int) $project->like_count),
            'views' => $this->when($has('views'), fn () => (int) $project->views),
            'liked_by_me' => $this->when($has('liked_by_me'), fn () => (bool) $project->liked_by_me),
            'saved_by_me' => $this->when($has('saved_by_me'), fn () => (bool) $project->saved_by_me),
            'saved_at' => $this->when($project->pivot?->created_at !== null, fn () => $project->pivot->created_at),

            'contributors' => $this->when($project->relationLoaded('contributors'), fn () => $project->contributors->map(fn ($u) => [
                'id' => $u->id, 'full_name' => $u->full_name, 'role' => $u->role,
            ])->values()),
            'media' => $this->when($project->relationLoaded('media'), fn () => $project->media->map(fn ($m) => [
                'id' => $m->id, 'media_type' => $m->media_type, 'url' => $m->url,
                'original_name' => $m->original_name, 'caption' => $m->caption,
            ])->values()),
        ];
    }
}
