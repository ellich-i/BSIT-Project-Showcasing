<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used for both creating and editing a project. */
class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The form sends technologies as "React, Node" and collaborators as "[3,7]".
        $techs = $this->input('technologies', []);
        if (is_string($techs)) {
            $techs = explode(',', $techs);
        }

        $ids = $this->input('contributor_ids');
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : 'invalid';
        }

        $clean = [
            'technologies' => collect((array) $techs)
                ->map(fn ($t) => trim((string) $t))->filter()->unique()->take(20)->values()->all(),
        ];

        // Left out of the form = leave the collaborators as they are.
        if ($this->has('contributor_ids')) {
            $clean['contributor_ids'] = $ids ?: [];
        }

        $this->merge($clean);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'category' => ['nullable', Rule::in(Project::CATEGORIES)],
            'project_type' => ['nullable', Rule::in(Project::PROJECT_TYPES)],
            // url:http,https refuses javascript: links (XSS through href).
            'project_url' => ['nullable', 'url:http,https', 'max:2000'],
            'github_url' => ['nullable', 'url:http,https', 'max:2000'],
            'technologies' => ['array', 'max:20'],
            'technologies.*' => ['string', 'max:60'],
            'contributor_ids' => ['nullable', 'array', 'max:20'],
            'contributor_ids.*' => ['integer', 'min:1', 'distinct'],
            // The type is read from the file's real contents, not its name.
            'cover_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Project title and description are required.',
            'description.required' => 'Project title and description are required.',
            'category.in' => 'Please choose a valid category.',
            'project_type.in' => 'Please choose a valid project type.',
            'cover_image.mimes' => 'Cover image must be JPG, PNG, or WEBP.',
            'contributor_ids.*' => 'Invalid collaborator list.',
        ];
    }

    /**
     * Only active students/teachers can be NEWLY credited. People who are
     * already credited on this project may stay. Returns the clean id list,
     * or null when someone is not available.
     */
    public function contributorIds(?Project $project, int $ownerId): ?array
    {
        $wanted = collect($this->validated('contributor_ids') ?? [])
            ->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $ownerId)->unique()->values();

        if ($wanted->isEmpty()) {
            return [];
        }

        $already = $project ? $project->contributors()->pluck('users.id') : collect();

        $found = User::query()
            ->whereIn('id', $wanted)
            ->whereIn('role', ['student', 'teacher'])
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $already))
            ->pluck('id');

        return $found->count() === $wanted->count() ? $wanted->all() : null;
    }
}
