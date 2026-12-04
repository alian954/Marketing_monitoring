<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientContract;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientContract>
 */
class ClientContractFactory extends Factory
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
            'title' => '年度代操合約',
            'starts_on' => now('Asia/Taipei')->subMonths(3)->toDateString(),
            'ends_on' => now('Asia/Taipei')->addMonths(9)->toDateString(),
            'auto_renews' => false,
            'currency_code' => 'TWD',
            'monthly_fee' => '50000.00',
            'monthly_service_hours' => '20.0',
            'monthly_report_count' => 1,
            'renewal_notice_days' => 30,
        ];
    }
}
