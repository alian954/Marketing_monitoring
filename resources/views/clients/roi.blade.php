@extends('layouts.app')

@section('title', $client->name.'｜投資報酬')

@section('content')
    @php
        use App\Models\ClientMonthlyCost;

        $currency = $report['currency_code'];
        $money = static fn (?float $value): string => $value === null ? '—' : number_format($value, 0);
        $ratio = static fn (?float $value, string $suffix = ''): string => $value === null ? '—' : rtrim(rtrim(number_format($value, 2), '0'), '.').$suffix;
        $basisLabel = match ($report['revenue_basis']) {
            'store' => '商店實際營收',
            'deals' => 'CRM 成交金額',
            default => null,
        };
        $ltv = $report['lifetime_value'];
        $funnel = $report['lead_funnel'];
        $totals = $report['totals'];
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">投資報酬</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜行銷投資報酬</h1>
            <p class="page-description">
                {{ $report['period']['from'] }} 至 {{ $report['period']['to'] }}，以 {{ $currency }} 計算。總投入＝廣告花費＋代理商費用（合約月費與代操服務費）＋其他行銷成本；
                @if ($basisLabel !== null)
                    回收以{{ $basisLabel }}計算。
                @else
                    尚無商店營收或 CRM 成交資料，無法計算投資報酬率。請到<a href="{{ route('clients.store-revenue.index', $client) }}">電商營收</a>或<a href="{{ route('clients.leads.index', $client) }}">名單成效</a>匯入資料。
                @endif
            </p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('contracts.index', ['client_id' => $client->id]) }}">合約</a>
            <a class="button button-secondary" href="{{ route('clients.cross-platform', $client) }}">跨平台總覽</a>
        </div>
    </div>

    <section class="stat-grid task-stat-grid" aria-label="投資報酬摘要">
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">總投入</span></div><strong class="stat-value">{{ $money($totals['investment']) }}</strong></article>
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">回收</span></div><strong class="stat-value">{{ $money($totals['revenue']) }}</strong></article>
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">投資報酬率</span></div><strong class="stat-value">{{ $ratio($totals['roi_percent'], '%') }}</strong></article>
        <article class="stat-card"><div class="stat-topline"><span class="stat-label">營收 ÷ 廣告花費</span></div><strong class="stat-value">{{ $ratio($totals['revenue_roas'], ' 倍') }}</strong></article>
    </section>

    <section class="panel spaced-top" aria-labelledby="roi-monthly-title">
        <div class="panel-header">
            <div>
                <h2 id="roi-monthly-title" class="panel-title">每月投入與回收</h2>
                @if ($report['excluded_cost_count'] > 0)
                    <p class="panel-description">有 {{ $report['excluded_cost_count'] }} 筆成本不是 {{ $currency }}，未列入計算。</p>
                @endif
            </div>
        </div>
        <div class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">每月廣告花費、代理商費用、其他成本、總投入、回收與投資報酬率</caption>
                <thead>
                    <tr>
                        <th scope="col">月份</th>
                        <th scope="col" class="numeric">廣告花費</th>
                        <th scope="col" class="numeric">代理商費用</th>
                        <th scope="col" class="numeric">其他成本</th>
                        <th scope="col" class="numeric">總投入</th>
                        <th scope="col" class="numeric">回收</th>
                        <th scope="col" class="numeric">損益</th>
                        <th scope="col" class="numeric">投資報酬率</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['months'] as $row)
                        <tr>
                            <th scope="row">{{ $row['month'] }}</th>
                            <td class="numeric">{{ $money($row['ad_spend']) }}</td>
                            <td class="numeric">{{ $money($row['agency_fee']) }}</td>
                            <td class="numeric">{{ $money($row['other_costs']) }}</td>
                            <td class="numeric">{{ $money($row['investment']) }}</td>
                            <td class="numeric">{{ $money($row['revenue']) }}</td>
                            <td class="numeric">{{ $money($row['profit']) }}</td>
                            <td class="numeric">{{ $ratio($row['roi_percent'], '%') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="roi-ltv-title">
        <div class="panel-header">
            <div>
                <h2 id="roi-ltv-title" class="panel-title">顧客終身價值與獲客成本</h2>
                <p class="panel-description">以近 12 個月的商店訂單估算：終身價值＝平均客單價 × 每位新客帶來的訂單數；獲客成本＝本頁期間總投入 ÷ 新客數。比值 3 倍以上通常代表獲客投資健康。</p>
            </div>
        </div>
        @if (! $ltv['has_data'])
            <p class="empty-copy panel-body">尚無商店訂單資料。</p>
        @else
            <dl class="task-detail-list panel-body">
                <dt>平均客單價</dt><dd>{{ $money($ltv['average_order_value']) }}</dd>
                <dt>每位新客平均訂單數</dt><dd>{{ $ratio($ltv['orders_per_customer'], ' 筆') }}</dd>
                <dt>回購訂單占比</dt><dd>{{ $ratio($ltv['returning_order_percent'], '%') }}</dd>
                <dt>估計顧客終身價值</dt><dd>{{ $money($ltv['lifetime_value']) }}</dd>
                <dt>獲客成本</dt><dd>{{ $money($ltv['acquisition_cost']) }}</dd>
                <dt>終身價值 ÷ 獲客成本</dt><dd>{{ $ratio($ltv['ltv_to_cac'], ' 倍') }}</dd>
            </dl>
            @if ($ltv['orders_per_customer'] === null)
                <p class="field-help panel-body">匯入的訂單沒有新客數，無法估算終身價值與回購占比。</p>
            @endif
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="roi-lead-title">
        <div class="panel-header">
            <div>
                <h2 id="roi-lead-title" class="panel-title">名單品質</h2>
                <p class="panel-description">依廣告平台比較有效名單率、成交率與每筆成交成本，找出帶來高品質名單的平台。</p>
            </div>
        </div>
        @if (! ($funnel['has_data'] ?? false))
            <p class="empty-copy panel-body">此期間沒有名單資料。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">各平台名單數、有效率、成交率、成交金額與成本</caption>
                    <thead>
                        <tr>
                            <th scope="col">平台</th>
                            <th scope="col" class="numeric">名單</th>
                            <th scope="col" class="numeric">有效名單率</th>
                            <th scope="col" class="numeric">成交率</th>
                            <th scope="col" class="numeric">成交金額</th>
                            <th scope="col" class="numeric">每筆有效名單成本</th>
                            <th scope="col" class="numeric">每筆成交成本</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ([...$funnel['rows'], $funnel['total']] as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td class="numeric">{{ number_format($row['leads']) }}</td>
                                <td class="numeric">{{ $ratio($row['qualified_rate_percent'], '%') }}</td>
                                <td class="numeric">{{ $ratio($row['win_rate_percent'], '%') }}</td>
                                <td class="numeric">{{ $money($row['deal_value']) }}</td>
                                <td class="numeric">{{ $money($row['cost_per_qualified_lead']) }}</td>
                                <td class="numeric">{{ $money($row['cost_per_deal']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel spaced-top" aria-labelledby="roi-costs-title">
        <div class="panel-header">
            <div>
                <h2 id="roi-costs-title" class="panel-title">其他行銷成本</h2>
                <p class="panel-description">素材製作、人力、KOL 與工具等廣告以外的支出。合約月費與代操服務費會自動從合約計算，不需重複輸入。</p>
            </div>
        </div>
        <div class="panel-body">
            @if ($canManage)
                <form action="{{ route('clients.roi.costs.store', $client) }}" method="POST" aria-labelledby="roi-costs-title">
                    @csrf
                    <div class="form-grid">
                        <div class="field-group">
                            <label class="field-label" for="cost-month">月份</label>
                            <input class="field-input{{ $errors->has('month') ? ' is-invalid' : '' }}" id="cost-month" name="month" type="month" value="{{ old('month', $currentMonth) }}" required>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="cost-category">類型</label>
                            <select class="field-select" id="cost-category" name="category" required>
                                @foreach (ClientMonthlyCost::CATEGORIES as $category => $label)
                                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="cost-currency">幣別</label>
                            <input class="field-input{{ $errors->has('currency_code') ? ' is-invalid' : '' }}" id="cost-currency" name="currency_code" type="text" maxlength="3" value="{{ old('currency_code', $currency) }}" required>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="cost-amount">金額</label>
                            <input class="field-input{{ $errors->has('amount') ? ' is-invalid' : '' }}" id="cost-amount" name="amount" type="number" min="0" step="0.01" value="{{ old('amount') }}" required>
                        </div>
                    </div>
                    <div class="field-group">
                        <label class="field-label" for="cost-note">說明（選填）</label>
                        <input class="field-input" id="cost-note" name="note" type="text" maxlength="200" value="{{ old('note') }}" placeholder="例：雙 11 主視覺與 6 支短影音">
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">新增成本</button>
                    </div>
                </form>
            @endif

            @if ($costs->isEmpty())
                <p class="empty-copy spaced-top">尚未記錄其他成本。</p>
            @else
                <div class="data-table-wrap spaced-top">
                    <table class="data-table">
                        <caption class="sr-only">已記錄的其他行銷成本</caption>
                        <thead>
                            <tr><th scope="col">月份</th><th scope="col">類型</th><th scope="col" class="numeric">金額</th><th scope="col">說明</th><th scope="col"><span class="sr-only">操作</span></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($costs as $cost)
                                <tr>
                                    <th scope="row">{{ $cost->month }}</th>
                                    <td>{{ $cost->categoryLabel() }}</td>
                                    <td class="numeric">{{ $cost->currency_code }} {{ number_format((float) $cost->amount) }}</td>
                                    <td>{{ $cost->note ?? '—' }}</td>
                                    <td>
                                        @if ($canManage)
                                            <form action="{{ route('clients.roi.costs.destroy', [$client, $cost]) }}" method="POST" class="inline-form">
                                                @csrf
                                                @method('DELETE')
                                                <button class="button button-quiet button-small" type="submit" aria-label="刪除 {{ $cost->month }} {{ $cost->categoryLabel() }}">刪除</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
