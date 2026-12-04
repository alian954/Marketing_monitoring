<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContract;
use App\Models\User;
use App\Services\ClientContractUsage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ClientContractController extends Controller
{
    private const MAX_CONTRACTS_PER_CLIENT = 100;

    /** @var array<string, string> */
    private const VALIDATION_MESSAGES = [
        'client_id.required' => '請選擇客戶。',
        'client_id.integer' => '所選客戶無效。',
        'title.required' => '請輸入合約名稱。',
        'title.max' => '合約名稱不得超過 120 個字。',
        'starts_on.required' => '請選擇開始日期。',
        'starts_on.date_format' => '開始日期格式無效。',
        'ends_on.date_format' => '結束日期格式無效。',
        'ends_on.after_or_equal' => '結束日期不可早於開始日期。',
        'currency_code.regex' => '幣別必須是 3 個英文字母。',
        'monthly_fee.numeric' => '月費必須是數字。',
        'monthly_fee.min' => '月費不可為負數。',
        'monthly_fee.max' => '月費超出可記錄範圍。',
        'ad_management_fee_percent.numeric' => '代操服務費比例必須是數字。',
        'ad_management_fee_percent.min' => '代操服務費比例不可為負數。',
        'ad_management_fee_percent.max' => '代操服務費比例不可超過 100%。',
        'monthly_service_hours.numeric' => '每月服務時數必須是數字。',
        'monthly_service_hours.min' => '每月服務時數不可為負數。',
        'monthly_service_hours.max' => '每月服務時數超出可記錄範圍。',
        'monthly_report_count.integer' => '每月報表數量必須是整數。',
        'monthly_report_count.min' => '每月報表數量不可為負數。',
        'monthly_report_count.max' => '每月報表數量超出可記錄範圍。',
        'renewal_notice_days.required' => '請設定續約提醒天數。',
        'renewal_notice_days.integer' => '續約提醒天數必須是整數。',
        'renewal_notice_days.min' => '續約提醒天數至少 1 天。',
        'renewal_notice_days.max' => '續約提醒天數不可超過 365 天。',
        'service_scope.max' => '服務範圍不得超過 5000 個字。',
        'notes.max' => '備註不得超過 5000 個字。',
    ];

    public function __construct(private readonly ClientContractUsage $usage) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $today = $this->today();
        $clientId = is_string($request->query('client_id')) && ctype_digit($request->query('client_id')) ? (int) $request->query('client_id') : null;
        $contracts = ClientContract::query()
            ->whereIn('client_id', Client::query()->select('id'))
            ->when($clientId !== null, static fn ($query) => $query->where('client_id', $clientId))
            ->with('client:id,name')
            ->orderByRaw('ends_on is null')
            ->orderBy('ends_on')
            ->limit(500)
            ->get();
        $usageByContract = $contracts
            ->filter(static fn (ClientContract $contract): bool => in_array($contract->status($today), [ClientContract::STATUS_ACTIVE, ClientContract::STATUS_EXPIRING], true))
            ->mapWithKeys(fn (ClientContract $contract): array => [$contract->getKey() => $this->usage->forMonth($contract, $today)]);

        return response()
            ->view('contracts.index', [
                'contracts' => $contracts,
                'usageByContract' => $usageByContract,
                'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
                'filters' => ['client_id' => $clientId],
                'today' => $today,
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate(['client_id' => ['required', 'integer'], ...$this->rules()], self::VALIDATION_MESSAGES);
        $client = Client::query()->find((int) $validated['client_id']);

        if (! $client instanceof Client) {
            return back()->withErrors(['client_id' => '所選客戶無效。'])->withInput();
        }

        if ($client->contracts()->count() >= self::MAX_CONTRACTS_PER_CLIENT) {
            return back()->withErrors(['title' => '每個客戶最多可保存 '.self::MAX_CONTRACTS_PER_CLIENT.' 份合約。'])->withInput();
        }

        $client->contracts()->create($this->attributes($request, $validated) + ['created_by_user_id' => $user->getKey()]);

        return redirect()->route('contracts.index', ['client_id' => $client->getKey()])->with('status', '已新增合約。');
    }

    public function edit(Request $request, ClientContract $contract): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->view('contracts.edit', [
                'contract' => $contract->load('client:id,name'),
                'usage' => $this->usage->forMonth($contract, $this->today()),
                'today' => $this->today(),
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, ClientContract $contract): RedirectResponse
    {
        $validated = $request->validate($this->rules(), self::VALIDATION_MESSAGES);
        $attributes = $this->attributes($request, $validated);

        if (($attributes['ends_on'] ?? null) !== $contract->ends_on?->toDateString() || $attributes['renewal_notice_days'] !== $contract->renewal_notice_days) {
            $attributes['renewal_reminded_at'] = null;
        }

        $contract->update($attributes);

        return redirect()->route('contracts.edit', $contract)->with('status', '已更新合約。');
    }

    public function destroy(Request $request, ClientContract $contract): RedirectResponse
    {
        $clientId = $contract->client_id;
        $contract->forceFill(['deleted_by_user_id' => $request->user()?->getAuthIdentifier()])->saveQuietly();
        $contract->delete();

        return redirect()->route('contracts.index', ['client_id' => $clientId])->with('status', '已將合約「'.$contract->title.'」移到回收桶，'.TrashController::RETENTION_DAYS.' 天內可還原。');
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'string', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'currency_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'ad_management_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monthly_service_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'monthly_report_count' => ['nullable', 'integer', 'min:0', 'max:255'],
            'renewal_notice_days' => ['required', 'integer', 'min:1', 'max:365'],
            'service_scope' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function attributes(Request $request, array $validated): array
    {
        $text = static function (mixed $value): ?string {
            $value = trim((string) $value);

            return $value === '' ? null : $value;
        };

        return [
            'title' => trim($validated['title']),
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'] ?? null,
            'auto_renews' => $request->boolean('auto_renews'),
            'currency_code' => strtoupper($text($validated['currency_code'] ?? null) ?? 'TWD'),
            'monthly_fee' => $text($validated['monthly_fee'] ?? null),
            'ad_management_fee_percent' => $text($validated['ad_management_fee_percent'] ?? null),
            'monthly_service_hours' => $text($validated['monthly_service_hours'] ?? null),
            'monthly_report_count' => $text($validated['monthly_report_count'] ?? null),
            'renewal_notice_days' => (int) $validated['renewal_notice_days'],
            'service_scope' => $text($validated['service_scope'] ?? null),
            'notes' => $text($validated['notes'] ?? null),
        ];
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Taipei')->startOfDay();
    }
}
