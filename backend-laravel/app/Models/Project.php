<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'Web Development', 'Mobile Application', 'Desktop Application',
        'Information Systems', 'Game Development', 'AI / Machine Learning',
        'Networking', 'Cybersecurity', 'IoT / Embedded', 'UI/UX & Design',
        'Other BSIT Projects',
    ];

    public const PROJECT_TYPES = [
        'capstone', 'course_project', 'assignment', 'lab_exercise',
        'personal', 'competition', 'teaching_material',
    ];

    /** user_id, status and rejection_reason are NOT fillable on purpose. */
    protected $fillable = [
        'title', 'description', 'category', 'project_type',
        'cover_image', 'project_url', 'github_url',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(ProjectMedia::class)->orderBy('id');
    }

    public function contributors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_contributors')->orderBy('full_name');
    }

    public function technologies(): BelongsToMany
    {
        return $this->belongsToMany(Technology::class, 'project_technology')->orderBy('name');
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_likes');
    }

    public function saves(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_saves');
    }

    public function views(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_views');
    }

    // ---- Local scopes (Week 11): name a query condition once ----

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function scopeByAuthorType(Builder $query, ?string $author): Builder
    {
        return match ($author) {
            'students' => $query->whereHas('owner', fn ($q) => $q->where('role', 'student')),
            'teachers' => $query->whereHas('owner', fn ($q) => $q->whereIn('role', ['teacher', 'admin'])),
            default => $query,
        };
    }

    /**
     * Everything a list or card needs, loaded in a fixed number of queries
     * (this is the fix for the N+1 problem): the owner, the technologies,
     * and the like/view counts, plus whether $viewerId liked or saved it.
     */
    public function scopeForCards(Builder $query, int $viewerId): Builder
    {
        return $query
            ->with(['owner:id,full_name,role,year_level,section,avatar_url', 'technologies:id,name'])
            ->withCount(['likes as like_count', 'views as views'])
            ->withExists([
                'likes as liked_by_me' => fn ($q) => $q->where('users.id', $viewerId),
                'saves as saved_by_me' => fn ($q) => $q->where('users.id', $viewerId),
            ]);
    }

    /** Make the technology list match the given names (creates new ones). */
    public function syncTechnologies(array $names): void
    {
        $ids = collect($names)
            ->map(fn ($name) => Technology::firstOrCreate(['name' => $name])->id)
            ->all();

        $this->technologies()->sync($ids);
    }
}
