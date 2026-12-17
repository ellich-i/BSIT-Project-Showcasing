<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    /**
     * Mass assignment guard: only these columns can be filled from an array.
     * role and status are NOT here, so a request can never set them.
     */
    protected $fillable = [
        'full_name', 'email', 'password',
        'student_id', 'year_level', 'section', 'avatar_url', 'bio',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'year_level' => 'integer',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** Projects where this user is credited as a collaborator. */
    public function contributedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_contributors')->withPivot('added_at');
    }

    public function savedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_saves')->withPivot('created_at');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isReviewer(): bool
    {
        return in_array($this->role, ['admin', 'teacher'], true);
    }

    /** Scope: accounts that can be picked as collaborators. */
    public function scopeAvailableForCredit($query)
    {
        return $query->where('status', 'active')->whereIn('role', ['student', 'teacher']);
    }

    /** The fields the front end is allowed to see about the signed-in user. */
    public function toSessionArray(): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'avatar_url' => $this->avatar_url,
            'bio' => $this->bio,
            'year_level' => $this->year_level,
            'section' => $this->section,
            'student_id' => $this->student_id,
        ];
    }
}
