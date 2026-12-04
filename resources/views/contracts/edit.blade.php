@extends('layouts.app')

@section('title', $contract->title.'｜合約與服務')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('contracts.index') }}">合約與服務</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $contract->title }}</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $contract->title }}</h1>
            <p class="page-description">
                {{ $contract->client->name }}・<span class="badge {{ $contract->statusBadgeClass($today) }}">{{ \App\Models\ClientContract::STATUSES[$contract->status($today)] }}</span>
                @if ($contract->renewal_reminded_at !== null)・已於 {{ $contract->renewal_reminded_at->timezone('Asia/Taipei')->format('Y/n/j') }} 寄送續約提醒@endif
            </p>
            <p class="page-description">@include('contracts.usage', ['usage' => $usage])</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('tasks.index', ['client_id' => $contract->client_id, 'show_closed' => 1]) }}">此客戶的任務</a>
        </div>
    </div>

    <section class="panel spaced-top" aria-labelledby="edit-contract-title">
        <div class="panel-header">
            <h2 id="edit-contract-title" class="panel-title">合約內容</h2>
        </div>
        <div class="panel-body">
            @if ($canManage)
                <form action="{{ route('contracts.update', $contract) }}" method="POST" aria-labelledby="edit-contract-title">
                    @csrf
                    @method('PATCH')
                    @include('contracts.form-fields', ['contract' => $contract])
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">儲存變更</button>
                    </div>
                </form>
                <form action="{{ route('contracts.destroy', $contract) }}" method="POST" class="spaced-top" data-confirm="確定刪除這份合約？會移到回收桶，30 天內可還原。">
                    @csrf
                    @method('DELETE')
                    <button class="button button-quiet button-small" type="submit">刪除合約</button>
                </form>
            @else
                <dl class="task-detail-list">
                    <dt>期間</dt><dd>{{ $contract->starts_on->format('Y/n/j') }}－{{ $contract->ends_on?->format('Y/n/j') ?? '不定期' }}</dd>
                    <dt>月費</dt><dd>{{ $contract->monthly_fee !== null ? $contract->currency_code.' '.number_format((float) $contract->monthly_fee) : '—' }}</dd>
                    <dt>服務範圍</dt><dd class="task-description">{{ $contract->service_scope ?? '—' }}</dd>
                </dl>
            @endif
        </div>
    </section>
@endsection
