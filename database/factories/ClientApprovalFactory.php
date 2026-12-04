<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientApproval;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientApproval>
 */
class ClientApprovalFactory extends Factory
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
            'type' => 'creative',
            'status' => ClientApproval::STATUS_PENDING,
            'current_version' => 1,
            'due_on' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (ClientApproval $approval): void {
            $approval->versions()->create([
                'version' => $approval->current_version,
                'description' => '第 '.$approval->current_version.' 版',
                'asset_url' => 'https://example.com/creative.png',
            ]);
        });
    }
}
