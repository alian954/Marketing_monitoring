<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientMonthlyCost;
use App\Models\User;
use App\Services\ClientMarketingReturnReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ClientRoiController extends Controller
{
    private const MAX_COSTS_PER_CLIENT = 2000;

    public function index(Request $request, Client $client, ClientMarketingReturnReport $report): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->view('clients.roi', [
                'client' => $client,
                'report' => $report->build($client, $user, CarbonImmutable::now()),
                'costs' => $client->monthlyCosts()->with('createdBy:id,name')->orderByDesc('month')->orderByDesc('id')->limit(100)->get(),
                'currentMonth' => CarbonImmutable::now('Asia/Taipei')->format('Y-m'),
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function storeCost(Request $request, Client $client): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'month' => ['required', 'string', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'],
            'category' => ['required', 'string', Rule::in(array_keys(ClientMonthlyCost::CATEGORIES))],
            'currency_code' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'month.required' => '請選擇月份。',
            'month.regex' => '月份格式無效。',
            'category.required' => '請選擇成本類型。',
            'category.in' => '所選成本類型無效。',
            'currency_code.required' => '請輸入幣別。',
            'currency_code.regex' => '幣別必須是 3 個英文字母。',
            'amount.required' => '請輸入金額。',
            'amount.numeric' => '金額必須是數字。',
            'amount.min' => '金額不可為負數。',
            'amount.max' => '金額超出可記錄範圍。',
            'note.max' => '說明不得超過 200 個字。',
        ]);

        if ($client->monthlyCosts()->count() >= self::MAX_COSTS_PER_CLIENT) {
            return back()->withErrors(['amount' => '每個客戶最多可保存 '.number_format(self::MAX_COSTS_PER_CLIENT).' 筆成本。'])->withInput();
        }

        $note = trim((string) ($validated['note'] ?? ''));
        $client->monthlyCosts()->create([
            'month' => $validated['month'],
            'category' => $validated['category'],
            'currency_code' => strtoupper($validated['currency_code']),
            'amount' => $validated['amount'],
            'note' => $note === '' ? null : $note,
            'created_by_user_id' => $user->getKey(),
        ]);

        return redirect()->route('clients.roi.index', $client)->with('status', '已新增成本。');
    }

    public function destroyCost(Client $client, ClientMonthlyCost $monthlyCost): RedirectResponse
    {
        $monthlyCost->delete();

        return redirect()->route('clients.roi.index', $client)->with('status', '已刪除成本。');
    }
}
