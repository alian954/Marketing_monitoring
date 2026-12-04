@extends('layouts.app')

@section('title', '服務狀態')

@section('content')
    @php
        use App\Services\IntegrationStatusReport as Report;

        $badgeClasses = [
            Report::STATUS_OK => 'badge-completed',
            Report::STATUS_WARNING => 'badge-warning',
            Report::STATUS_ERROR => 'badge-critical',
            Report::STATUS_NOT_CONNECTED => 'badge-stale',
        ];
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">服務狀態</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">第三方服務狀態</h1>
            <p class="page-description">檢查 GA4、廣告平台、Search Console、LINE、通知、Webhook 與 PageSpeed Insights 是否正常運作。串接失效時報表與警示會停止更新，請依說明處理。</p>
        </div>
    </div>

    <section class="panel spaced-top" aria-labelledby="integration-status-title">
        <div class="panel-header">
            <h2 id="integration-status-title" class="panel-title">服務</h2>
        </div>
        <div class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">每個第三方服務的狀態、說明與最近成功時間</caption>
                <thead>
                    <tr>
                        <th scope="col">服務</th>
                        <th scope="col">狀態</th>
                        <th scope="col">說明</th>
                        <th scope="col">最近成功</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row">
                                @if ($row['url'] !== null)
                                    <a href="{{ $row['url'] }}">{{ $row['label'] }}</a>
                                @else
                                    {{ $row['label'] }}
                                @endif
                            </th>
                            <td><span class="badge {{ $badgeClasses[$row['status']] }}">{{ Report::STATUS_LABELS[$row['status']] }}</span></td>
                            <td>{{ $row['message'] }}</td>
                            <td>{{ $row['checked_at']?->timezone('Asia/Taipei')->format('Y/n/j H:i') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
