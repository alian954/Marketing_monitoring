@extends('layouts.app')

@section('title', '合約與服務')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">合約與服務</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">合約與服務</h1>
            <p class="page-description">記錄每個客戶的合約期間、月費、代操服務費與每月包含的工時和報表。本月工時以當月完成任務登記的工時加總；合約到期前會寄送續約提醒給組織擁有者與建立者。</p>
        </div>
    </div>

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="create-contract-title">
            <div class="panel-header">
                <h2 id="create-contract-title" class="panel-title">新增合約</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('contracts.store') }}" method="POST" aria-labelledby="create-contract-title">
                    @csrf
                    <div class="field-group">
                        <label class="field-label" for="contract-client">客戶</label>
                        <select class="field-select{{ $errors->has('client_id') ? ' is-invalid' : '' }}" id="contract-client" name="client_id" required>
                            <option value="">選擇客戶</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}" @selected((string) old('client_id', $filters['client_id']) === (string) $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('contracts.form-fields', ['contract' => null])
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">新增合約</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="contract-list-title">
        <div class="panel-header">
            <h2 id="contract-list-title" class="panel-title">合約</h2>
            <form method="GET" action="{{ route('contracts.index') }}" class="task-filter-form" aria-label="篩選合約">
                <label class="sr-only" for="contract-filter-client">客戶</label>
                <select class="field-select" id="contract-filter-client" name="client_id">
                    <option value="">全部客戶</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected($filters['client_id'] === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary button-small" type="submit">篩選</button>
            </form>
        </div>
        @if ($contracts->isEmpty())
            <p class="empty-copy panel-body">尚未新增合約。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">合約的客戶、期間、狀態、月費與本月服務用量</caption>
                    <thead>
                        <tr>
                            <th scope="col">合約</th>
                            <th scope="col">客戶</th>
                            <th scope="col">期間</th>
                            <th scope="col">狀態</th>
                            <th scope="col" class="numeric">月費</th>
                            <th scope="col">本月用量</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contracts as $contract)
                            <tr>
                                <th scope="row"><a href="{{ route('contracts.edit', $contract) }}">{{ $contract->title }}</a></th>
                                <td>{{ $contract->client->name }}</td>
                                <td>
                                    {{ $contract->starts_on->format('Y/n/j') }}－{{ $contract->ends_on?->format('Y/n/j') ?? '不定期' }}
                                    @if (($days = $contract->daysUntilEnd($today)) !== null && $days >= 0)
                                        <span class="secondary-text">（剩 {{ $days }} 天）</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $contract->statusBadgeClass($today) }}">{{ \App\Models\ClientContract::STATUSES[$contract->status($today)] }}</span>
                                    @if ($contract->auto_renews)<span class="secondary-text">自動續約</span>@endif
                                </td>
                                <td class="numeric">{{ $contract->monthly_fee !== null ? $contract->currency_code.' '.number_format((float) $contract->monthly_fee) : '—' }}</td>
                                <td>
                                    @if ($usageByContract->has($contract->id))
                                        @include('contracts.usage', ['usage' => $usageByContract->get($contract->id)])
                                    @else
                                        —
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
