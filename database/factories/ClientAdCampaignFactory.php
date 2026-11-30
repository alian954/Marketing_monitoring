<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientAdCampaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientAdCampaign>
 */
class ClientAdCampaignFactory extends Factory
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
            'source' => 'google_ads',
            'account_id' => '1234567890',
            'campaign_id' => fake()->unique()->numerify('9########'),
            'campaign_name' => fake()->words(3, true),
            'currency_code' => 'TWD',
            'spend_amount' => '1000',
            'spend_from_on' => now('Asia/Taipei')->subDays(30)->toDateString(),
            'spend_to_on' => now('Asia/Taipei')->subDay()->toDateString(),
        ];
    }
}
