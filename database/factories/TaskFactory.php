<?php

namespace Database\Factories;

use App\Models\Checklist;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'wedding_id' => Wedding::factory(),
            'checklist_id' => null,
            'event_id' => null,
            'title' => fake()->sentence(3),
            'description' => null,
            'due_date' => '2027-05-01',
            'status' => 'todo',
            'priority' => 'medium',
            'completed_at' => null,
        ];
    }

    public function grouped(Checklist $checklist): static
    {
        return $this->state(fn (array $attributes): array => [
            'wedding_id' => $checklist->wedding_id,
            'checklist_id' => $checklist->id,
        ]);
    }
}
