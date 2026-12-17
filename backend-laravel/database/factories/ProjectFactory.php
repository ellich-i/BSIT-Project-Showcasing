<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'category' => fake()->randomElement(Project::CATEGORIES),
            'project_type' => fake()->randomElement(Project::PROJECT_TYPES),
        ];
    }

    public function approved(): static
    {
        return $this->afterMaking(fn (Project $project) => $project->status = 'approved');
    }
}
