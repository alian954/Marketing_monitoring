@extends('layouts.app')

@section('title', '回收桶')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <span aria-current="page">回收桶</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">回收桶</h1>
            <p class="page-description">刪除的工作任務、素材審核與合約會保留 {{ $retentionDays }} 天，期間內可還原（留言、附件與版本紀錄一併還原），之後會自動永久刪除。</p>
        </div>
    </div>

    @foreach ($groups as $type => $group)
        <section class="panel spaced-top" aria-labelledby="trash-{{ $type }}-title">
            <div class="panel-header">
                <h2 id="trash-{{ $type }}-title" class="panel-title">{{ $group['label'] }}</h2>
            </div>
            @if ($group['items']->isEmpty())
                <p class="empty-copy panel-body">沒有已刪除的{{ $group['label'] }}。</p>
            @else
                <div class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">已刪除的{{ $group['label'] }}、客戶、刪除者與自動清除日期</caption>
                        <thead>
                            <tr><th scope="col">名稱</th><th scope="col">客戶</th><th scope="col">刪除者</th><th scope="col">自動清除</th><th scope="col"><span class="sr-only">操作</span></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($group['items'] as $item)
                                <tr>
                                    <th scope="row">{{ $item->title }}</th>
                                    <td>{{ $item->client?->name ?? '—' }}</td>
                                    <td>{{ $item->deletedBy?->name ?? '—' }}・{{ $item->deleted_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</td>
                                    <td>{{ $item->deleted_at->addDays($retentionDays)->timezone('Asia/Taipei')->format('Y/n/j') }}</td>
                                    <td>
                                        @if ($canManage)
                                            <form action="{{ route('trash.restore', [$type, $item->id]) }}" method="POST" class="inline-form">
                                                @csrf
                                                <button class="button button-secondary button-small" type="submit" aria-label="還原：{{ $item->title }}">還原</button>
                                            </form>
                                            <form action="{{ route('trash.destroy', [$type, $item->id]) }}" method="POST" class="inline-form" data-confirm="確定永久刪除「{{ $item->title }}」？此操作無法復原。">
                                                @csrf
                                                @method('DELETE')
                                                <button class="button button-quiet button-small" type="submit" aria-label="永久刪除：{{ $item->title }}">永久刪除</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach
@endsection
