<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientTask>
 */
class ClientTaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'title' => fake()->sentence(4),
            'description' => null,
            'status' => ClientTask::STATUS_TODO,
            'priority' => ClientTask::PRIORITY_MEDIUM,
            'due_on' => null,
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status,
            'completed_at' => $status === ClientTask::STATUS_DONE ? now() : null,
        ]);
    }
}
