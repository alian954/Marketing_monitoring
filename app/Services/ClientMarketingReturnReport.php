<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientContract;
use App\Models\ClientLead;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The full return on a client's marketing: ad spend plus agency fees and other recorded costs against actual
 * revenue (store orders, or won CRM deals when there is no store), with customer lifetime value, acquisition
 * cost and lead quality.
 */
class ClientMarketingReturnReport
{
    public const MONTHS = 6;

    private const TIMEZONE = 'Asia/Taipei';

    public function __construct(private readonly ClientCrossPlatformReport $crossPlatformReport) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Client $client, User $user, CarbonImmutable $now): array
    {
        $today = $now->setTimezone(self::TIMEZONE)->startOfDay();
        $firstMonth = $today->subDay()->startOfMonth()->subMonths(self::MONTHS - 1);
        $period = ['from' => $firstMonth->toDateString(), 'to' => $today->subDay()->toDateString()];
        $report = $this->crossPlatformReport->build($client, $user, $period);
        $overview = $report['overview'];
        $currency = $overview['primary_currency_code'] ?? $client->reporting_currency_code ?? 'TWD';
        $months = [];

        for ($month = $firstMonth; $month->lessThanOrEqualTo($today->subDay()); $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = [
                'month' => $month->format('Y-m'),
                'ad_spend' => 0.0,
                'conversions' => 0.0,
                'agency_fee' => 0.0,
                'other_costs' => 0.0,
                'store_revenue' => 0.0,
                'store_orders' => 0,
                'new_customers' => 0,
                'won_deal_value' => 0.0,
            ];
        }

        foreach ($overview['daily'] as $day) {
            $key = substr((string) $day['date'], 0, 7);

            if (! isset($months[$key])) {
                continue;
            }

            foreach ($day as $field => $value) {
                if (str_ends_with((string) $field, '_spend')) {
                    $months[$key]['ad_spend'] += (float) $value;
                }
            }

            $months[$key]['conversions'] += (float) ($day['conversions'] ?? 0);
        }

        $client->storeOrders()
            ->where('currency_code', $currency)
            ->whereDate('ordered_on', '>=', $period['from'])
            ->whereDate('ordered_on', '<=', $period['to'])
            ->get(['ordered_on', 'revenue', 'orders_count', 'new_customer_orders'])
            ->each(function ($order) use (&$months): void {
                $key = $order->ordered_on->format('Y-m');
                $months[$key]['store_revenue'] += (float) $order->revenue;
                $months[$key]['store_orders'] += (int) $order->orders_count;
                $months[$key]['new_customers'] += (int) ($order->new_customer_orders ?? 0);
            });

        $client->leads()
            ->where('stage', ClientLead::STAGE_WON)
            ->where('currency_code', $currency)
            ->whereDate('won_on', '>=', $period['from'])
            ->whereDate('won_on', '<=', $period['to'])
            ->get(['won_on', 'deal_value'])
            ->each(function (ClientLead $lead) use (&$months): void {
                $months[$lead->won_on->format('Y-m')]['won_deal_value'] += (float) $lead->deal_value;
            });

        $excludedCostCount = 0;

        foreach ($client->monthlyCosts()->whereIn('month', array_keys($months))->get() as $cost) {
            if ($cost->currency_code !== $currency) {
                $excludedCostCount++;

                continue;
            }

            $months[$cost->month]['other_costs'] += (float) $cost->amount;
        }

        $contracts = $client->contracts()->get();

        foreach ($months as $key => $row) {
            $monthStart = CarbonImmutable::createFromFormat('!Y-m', $key, self::TIMEZONE);
            $contract = $contracts->first(static fn (ClientContract $contract): bool => $contract->starts_on->lessThanOrEqualTo($monthStart->endOfMonth())
                && ($contract->ends_on === null || $contract->ends_on->greaterThanOrEqualTo($monthStart)));

            if ($contract instanceof ClientContract && $contract->currency_code === $currency) {
                $months[$key]['agency_fee'] = (float) ($contract->monthly_fee ?? 0)
                    + $row['ad_spend'] * (float) ($contract->ad_management_fee_percent ?? 0) / 100;
            }
        }

        $hasStoreRevenue = array_sum(array_column($months, 'store_orders')) > 0;
        $hasWonDeals = array_sum(array_column($months, 'won_deal_value')) > 0;
        $revenueBasis = match (true) {
            $hasStoreRevenue => 'store',
            $hasWonDeals => 'deals',
            default => null,
        };

        foreach ($months as $key => $row) {
            $months[$key] = $row + $this->ratios($row, $revenueBasis);
        }

        $totals = array_fill_keys(['ad_spend', 'conversions', 'agency_fee', 'other_costs', 'store_revenue', 'store_orders', 'new_customers', 'won_deal_value'], 0);

        foreach ($months as $row) {
            foreach (array_keys($totals) as $field) {
                $totals[$field] += $row[$field];
            }
        }

        $totals += $this->ratios($totals, $revenueBasis);

        return [
            'period' => $period,
            'currency_code' => $currency,
            'revenue_basis' => $revenueBasis,
            'months' => array_values($months),
            'totals' => $totals,
            'lifetime_value' => $this->lifetimeValue($client, $currency, $today, $totals),
            'lead_funnel' => $report['lead_funnel'],
            'excluded_cost_count' => $excludedCostCount,
        ];
    }

    /**
     * @param  array<string, float|int>  $row
     * @return array{investment: float, revenue: float|null, profit: float|null, roi_percent: float|null, revenue_roas: float|null}
     */
    private function ratios(array $row, ?string $revenueBasis): array
    {
        $investment = (float) $row['ad_spend'] + (float) $row['agency_fee'] + (float) $row['other_costs'];
        $revenue = match ($revenueBasis) {
            'store' => (float) $row['store_revenue'],
            'deals' => (float) $row['won_deal_value'],
            default => null,
        };

        return [
            'investment' => round($investment, 2),
            'revenue' => $revenue === null ? null : round($revenue, 2),
            'profit' => $revenue === null ? null : round($revenue - $investment, 2),
            'roi_percent' => $revenue !== null && $investment > 0 ? round(($revenue - $investment) / $investment * 100, 1) : null,
            'revenue_roas' => $revenue !== null && (float) $row['ad_spend'] > 0 ? round($revenue / (float) $row['ad_spend'], 2) : null,
        ];
    }

    /**
     * Estimated from the last 12 months of store orders: average order value times orders per new customer.
     *
     * @param  array<string, float|int|null>  $totals
     * @return array{has_data: bool, average_order_value: float|null, orders_per_customer: float|null, returning_order_percent: float|null, lifetime_value: float|null, acquisition_cost: float|null, ltv_to_cac: float|null}
     */
    private function lifetimeValue(Client $client, string $currency, CarbonImmutable $today, array $totals): array
    {
        $year = $client->storeOrders()
            ->where('currency_code', $currency)
            ->whereDate('ordered_on', '>=', $today->subYear()->toDateString())
            ->whereDate('ordered_on', '<', $today->toDateString())
            ->selectRaw('SUM(revenue) as revenue_total, SUM(orders_count) as orders_total, SUM(new_customer_orders) as new_total, COUNT(new_customer_orders) as new_known')
            ->first();
        $revenue = (float) ($year->revenue_total ?? 0);
        $orders = (int) ($year->orders_total ?? 0);
        $newCustomers = (int) ($year->new_total ?? 0);
        $hasNewCustomerData = (int) ($year->new_known ?? 0) > 0 && $newCustomers > 0;
        $averageOrderValue = $orders > 0 ? round($revenue / $orders, 2) : null;
        $ordersPerCustomer = $hasNewCustomerData ? round($orders / $newCustomers, 2) : null;
        $lifetimeValue = $averageOrderValue !== null && $ordersPerCustomer !== null ? round($averageOrderValue * $ordersPerCustomer, 2) : null;
        $acquisitionCost = (int) $totals['new_customers'] > 0 ? round((float) $totals['investment'] / (int) $totals['new_customers'], 2) : null;

        return [
            'has_data' => $orders > 0,
            'average_order_value' => $averageOrderValue,
            'orders_per_customer' => $ordersPerCustomer,
            'returning_order_percent' => $hasNewCustomerData ? round(max(0, $orders - $newCustomers) / $orders * 100, 1) : null,
            'lifetime_value' => $lifetimeValue,
            'acquisition_cost' => $acquisitionCost,
            'ltv_to_cac' => $lifetimeValue !== null && $acquisitionCost !== null && $acquisitionCost > 0 ? round($lifetimeValue / $acquisitionCost, 2) : null,
        ];
    }
}
