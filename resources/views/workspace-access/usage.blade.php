@extends('layouts.app')

@section('title', '方案與用量')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('team.index') }}">組織成員</a><span aria-hidden="true">/</span>
        <span aria-current="page">方案與用量</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">方案與用量</h1>
            <p class="page-description">
                方案：{{ $organization?->plan_name ?? '未設定' }}
                @if ($organization?->subscription_ends_on !== null)・到期日 {{ $organization->subscription_ends_on->format('Y/n/j') }}@endif
                。用量接近上限時請聯絡我們調整方案。
            </p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('trials.index') }}">申請試用或升級</a>
        </div>
    </div>

    <section class="panel spaced-top" aria-labelledby="usage-title">
        <div class="panel-header">
            <h2 id="usage-title" class="panel-title">用量</h2>
        </div>
        <div class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">各項資源的目前用量、上限與使用比例</caption>
                <thead>
                    <tr><th scope="col">項目</th><th scope="col" class="numeric">目前用量</th><th scope="col" class="numeric">上限</th><th scope="col">使用比例</th></tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $percent = $row['limit'] !== null && $row['limit'] > 0 ? (int) round($row['used'] / $row['limit'] * 100) : null;
                        @endphp
                        <tr>
                            <th scope="row">{{ $row['label'] }}@if ($row['note'] !== null)<span class="secondary-text annotation-note">{{ $row['note'] }}</span>@endif</th>
                            <td class="numeric">{{ is_float($row['used']) ? number_format($row['used'], 1) : number_format($row['used']) }} {{ $row['unit'] }}</td>
                            <td class="numeric">{{ $row['limit'] === null ? '不限' : number_format($row['limit']).' '.$row['unit'] }}</td>
                            <td>
                                @if ($percent === null)
                                    —
                                @else
                                    <span class="badge {{ $percent >= 100 ? 'badge-critical' : ($percent >= 80 ? 'badge-warning' : 'badge-completed') }}">{{ $percent }}%</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
