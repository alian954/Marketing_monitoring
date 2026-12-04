@extends('layouts.app')

@section('title', $client->name.'｜轉換追蹤健康檢查')

@section('content')
    @php
        use App\Services\ClientConversionTrackingHealth as TrackingHealth;

        $badgeClasses = [
            TrackingHealth::STATUS_OK => 'badge-completed',
            TrackingHealth::STATUS_WARNING => 'badge-warning',
            TrackingHealth::STATUS_CRITICAL => 'badge-critical',
            TrackingHealth::STATUS_UNKNOWN => 'badge-stale',
        ];
        $recentDays = array_slice($health['daily'], -14);
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">轉換追蹤健康檢查</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜轉換追蹤健康檢查</h1>
            <p class="page-description">
                檢查 {{ $health['period']['from'] }} 至 {{ $health['period']['to'] }} 的追蹤狀況：網站追蹤碼、UTM、轉換是否停止或驟降、廣告平台與 GA4 的差異，以及資料同步。
                整體狀態：<span class="badge {{ $badgeClasses[$health['overall']] }}">{{ TrackingHealth::STATUS_LABELS[$health['overall']] }}</span>
            </p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('clients.cross-platform', $client) }}">跨平台總覽</a>
            <a class="button button-secondary" href="{{ route('tasks.index', ['client_id' => $client->id]) }}">工作任務</a>
        </div>
    </div>

    <section class="panel spaced-top" aria-labelledby="tracking-check-title">
        <div class="panel-header">
            <h2 id="tracking-check-title" class="panel-title">檢查項目</h2>
        </div>
        <div class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">每個追蹤檢查項目的狀態與說明</caption>
                <thead>
                    <tr>
                        <th scope="col">項目</th>
                        <th scope="col">狀態</th>
                        <th scope="col">說明</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($health['checks'] as $check)
                        <tr>
                            <th scope="row">{{ $check['label'] }}</th>
                            <td><span class="badge {{ $badgeClasses[$check['status']] }}">{{ TrackingHealth::STATUS_LABELS[$check['status']] }}</span></td>
                            <td>{{ $check['message'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="tracking-daily-title">
        <div class="panel-header">
            <div>
                <h2 id="tracking-daily-title" class="panel-title">最近 14 天花費與轉換</h2>
                <p class="panel-description">主要幣別的廣告花費與平台回報轉換。有花費但轉換為 0 的日子會標示。</p>
            </div>
        </div>
        @if ($recentDays === [])
            <p class="empty-copy panel-body">此期間沒有已同步的廣告資料。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">每日廣告花費與轉換數</caption>
                    <thead>
                        <tr>
                            <th scope="col">日期</th>
                            <th scope="col" class="numeric">花費</th>
                            <th scope="col" class="numeric">轉換</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentDays as $day)
                            <tr>
                                <th scope="row">{{ $day['date'] }}</th>
                                <td class="numeric">{{ number_format($day['spend'], 0) }}</td>
                                <td class="numeric">
                                    {{ rtrim(rtrim(number_format($day['conversions'], 2), '0'), '.') }}
                                    @if ($day['spend'] > 0 && $day['conversions'] <= 0)
                                        <span class="badge badge-warning">無轉換</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
