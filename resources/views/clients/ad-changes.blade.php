@extends('layouts.app')

@section('title', $client->name.'｜廣告異動紀錄')

@section('content')
    @php
        use App\Models\ClientAdChangeLog;

        $canManage = ! auth()->user()?->isReadOnlyWorkspaceMember();
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">廣告異動紀錄</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜廣告異動紀錄</h1>
            <p class="page-description">每次檢查廣告投放狀態時，系統會比對已連結活動的狀態、名稱與預算，以及廣告帳戶狀態，有變化就自動記錄。可在每筆異動補上調整人員與原因，異動也會標在跨平台總覽的每日圖表上。</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('clients.annotations.index', $client) }}">行銷日曆</a>
            <a class="button button-secondary" href="{{ route('clients.cross-platform', $client) }}">跨平台總覽</a>
        </div>
    </div>

    @if (! $isTracking)
        <div class="alert alert-warning spaced-top" role="status">
            <p>此客戶尚未啟用「投放問題」行銷警示，系統不會檢查廣告狀態，也不會記錄異動。請到<a href="{{ route('clients.marketing-alerts.index', $client) }}">行銷警示</a>新增「投放問題」規則。</p>
        </div>
    @elseif ($lastObservedAt !== null)
        <p class="secondary-text spaced-top">最近一次讀取廣告狀態：<time datetime="{{ \Carbon\CarbonImmutable::parse($lastObservedAt)->toIso8601String() }}">{{ \Carbon\CarbonImmutable::parse($lastObservedAt)->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time></p>
    @endif

    <section class="panel spaced-top" aria-labelledby="ad-change-list-title">
        <div class="panel-header">
            <div>
                <h2 id="ad-change-list-title" class="panel-title">異動紀錄</h2>
                <p class="panel-description">共 {{ number_format($totalCount) }} 筆，顯示最近 {{ number_format($changes->count()) }} 筆。Meta 預算只顯示調整幅度。</p>
            </div>
            <form method="GET" action="{{ route('clients.ad-changes.index', $client) }}" class="task-filter-form" aria-label="篩選異動">
                <label class="sr-only" for="ad-change-source">平台</label>
                <select class="field-select" id="ad-change-source" name="source">
                    <option value="">全部平台</option>
                    @foreach (ClientAdChangeLog::SOURCES as $source => $label)
                        <option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="sr-only" for="ad-change-type">類型</label>
                <select class="field-select" id="ad-change-type" name="type">
                    <option value="">全部類型</option>
                    @foreach (ClientAdChangeLog::TYPES as $type => $label)
                        <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary button-small" type="submit">篩選</button>
            </form>
        </div>
        @if ($changes->isEmpty())
            <p class="empty-copy panel-body">尚無異動紀錄。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">廣告異動的時間、平台、對象、變更內容與說明</caption>
                    <thead>
                        <tr>
                            <th scope="col">偵測時間</th>
                            <th scope="col">平台</th>
                            <th scope="col">對象</th>
                            <th scope="col">變更</th>
                            <th scope="col">調整人員與原因</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($changes as $change)
                            <tr>
                                <td><time datetime="{{ $change->detected_at->toIso8601String() }}">{{ $change->detected_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time></td>
                                <td>{{ $change->sourceLabel() }}</td>
                                <th scope="row">
                                    {{ $change->subject_name }}
                                    @if ($change->target !== null)
                                        <span class="secondary-text annotation-note">{{ $change->target->tag }}</span>
                                    @endif
                                </th>
                                <td><strong>{{ $change->typeLabel() }}</strong>：{{ $change->summary() }}</td>
                                <td>
                                    @if ($canManage)
                                        <form action="{{ route('clients.ad-changes.update', [$client, $change]) }}" method="POST" class="inline-form">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="ad-change-note-{{ $change->id }}">說明：{{ $change->subject_name }}</label>
                                            <input class="field-input" id="ad-change-note-{{ $change->id }}" name="note" type="text" maxlength="500" value="{{ $change->note }}" placeholder="例：小明，配合雙 11 加碼">
                                            <button class="button button-quiet button-small" type="submit">儲存</button>
                                        </form>
                                    @else
                                        {{ $change->note ?? '—' }}
                                    @endif
                                    @if ($change->notedBy !== null)
                                        <span class="secondary-text annotation-note">由 {{ $change->notedBy->name }} 補充</span>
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
