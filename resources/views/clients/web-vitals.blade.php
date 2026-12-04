@extends('layouts.app')

@section('title', $client->name.'｜Core Web Vitals')

@section('content')
    @php
        use App\Models\MonitorWebVital as Vital;

        $formatSeconds = static fn (?int $milliseconds): string => $milliseconds === null ? '—' : number_format($milliseconds / 1000, 1).' 秒';
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">Core Web Vitals</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜Core Web Vitals</h1>
            <p class="page-description">每週以 Google PageSpeed Insights 檢測此客戶監測頁面的行動版速度。有足夠真實使用者資料時採用 Chrome 使用者體驗報告，否則採用實驗室模擬值。標準：LCP 2.5 秒內、CLS 0.1 以下、INP 200 毫秒內為良好。</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('clients.tracking-health', $client) }}">追蹤健康</a>
        </div>
    </div>

    @unless ($hasApiKey)
        <p class="secondary-text spaced-top">尚未設定 PAGESPEED_API_KEY，將使用 Google 的匿名額度，監測頁面較多時可能檢測失敗。</p>
    @endunless

    <section class="panel spaced-top" aria-labelledby="web-vitals-title">
        <div class="panel-header">
            <h2 id="web-vitals-title" class="panel-title">最新檢測結果</h2>
        </div>
        @if ($rows->isEmpty())
            <p class="empty-copy panel-body">此客戶沒有監測項目。請先在監測項目指定此客戶。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">每個監測頁面的效能分數、LCP、CLS、INP 與檢測時間</caption>
                    <thead>
                        <tr>
                            <th scope="col">頁面</th>
                            <th scope="col" class="numeric">效能分數</th>
                            <th scope="col">LCP</th>
                            <th scope="col">CLS</th>
                            <th scope="col">INP</th>
                            <th scope="col">資料來源</th>
                            <th scope="col">近期分數</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $latest = $row['latest'];
                                $values = $latest?->coreValues();
                            @endphp
                            <tr>
                                <th scope="row"><a href="{{ route('monitors.show', $row['monitor']) }}">{{ $row['monitor']->name ?: $row['monitor']->url }}</a><span class="secondary-text annotation-note">{{ $row['monitor']->url }}</span></th>
                                @if ($latest === null)
                                    <td class="numeric">—</td>
                                    <td colspan="5">
                                        @if ($row['history']->first()?->error !== null)
                                            檢測失敗：{{ $row['history']->first()->error }}
                                        @else
                                            尚未檢測，會在下次每週排程檢測。
                                        @endif
                                    </td>
                                @else
                                    <td class="numeric">{{ $latest->performance_score ?? '—' }}</td>
                                    <td><span class="badge {{ Vital::ratingBadgeClass(Vital::rating('lcp', $values['lcp'])) }}">{{ $formatSeconds($values['lcp']) }}</span></td>
                                    <td><span class="badge {{ Vital::ratingBadgeClass(Vital::rating('cls', $values['cls'])) }}">{{ $values['cls'] === null ? '—' : number_format($values['cls'], 2) }}</span></td>
                                    <td><span class="badge {{ Vital::ratingBadgeClass(Vital::rating('inp', $values['inp'])) }}">{{ $values['inp'] === null ? '無資料' : number_format($values['inp']).' 毫秒' }}</span></td>
                                    <td>{{ $values['source'] }}<span class="secondary-text annotation-note">{{ $latest->measured_at->timezone('Asia/Taipei')->format('Y/n/j') }}</span></td>
                                    <td>{{ $row['history']->whereNull('error')->reverse()->pluck('performance_score')->map(static fn ($score) => $score ?? '—')->implode(' → ') }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
