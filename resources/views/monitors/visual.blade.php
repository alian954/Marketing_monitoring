@extends('layouts.app')

@section('title', ($monitor->name ?: $monitor->url).'｜視覺與表單檢查')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('monitors.index') }}">監測項目</a><span aria-hidden="true">/</span>
        <a href="{{ route('monitors.show', $monitor) }}">{{ $monitor->name ?: $monitor->url }}</a><span aria-hidden="true">/</span>
        <span aria-current="page">視覺與表單檢查</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">視覺與表單檢查</h1>
            <p class="page-description">每天以瀏覽器打開 {{ $monitor->url }} 並截圖（桌面版 1366×900），與基準畫面逐區比對。畫面變化超過門檻、或指定的表單與按鈕不見時，會寄信通知並觸發 Webhook。系統不會送出表單。</p>
        </div>
        @if ($canManage && $setting !== null)
            <div class="heading-actions">
                <form action="{{ route('monitors.visual.capture', $monitor) }}" method="POST" class="inline-form">
                    @csrf
                    <button class="button button-secondary" type="submit">立即截圖</button>
                </form>
            </div>
        @endif
    </div>

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="visual-settings-title">
            <div class="panel-header">
                <h2 id="visual-settings-title" class="panel-title">設定</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('monitors.visual.update', $monitor) }}" method="POST" aria-labelledby="visual-settings-title">
                    @csrf
                    @method('PATCH')
                    <div class="field-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $setting?->enabled ?? true))>
                            每天截圖檢查此頁面
                        </label>
                    </div>
                    <div class="form-grid">
                        <div class="field-group">
                            <label class="field-label" for="visual-threshold">變更門檻（%）</label>
                            <input class="field-input{{ $errors->has('threshold_percent') ? ' is-invalid' : '' }}" id="visual-threshold" name="threshold_percent" type="number" min="0.5" max="100" step="0.5" value="{{ old('threshold_percent', $setting?->threshold_percent ?? 10) }}" required>
                            <p class="field-help">畫面有多少比例的區塊變動才通知。輪播或動態內容較多的頁面請調高。</p>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="visual-selector">必須可見的元素（選填）</label>
                            <input class="field-input{{ $errors->has('required_selector') ? ' is-invalid' : '' }}" id="visual-selector" name="required_selector" type="text" maxlength="255" value="{{ old('required_selector', $setting?->required_selector) }}" placeholder="例：form#contact button[type=submit]">
                            <p class="field-help">CSS 選擇器，用來確認名單表單、購買按鈕或 LINE 加好友按鈕仍然顯示。</p>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">{{ $setting === null ? '啟用視覺檢查' : '儲存設定' }}</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    @if ($setting === null)
        <p class="empty-copy spaced-top">尚未啟用視覺檢查。</p>
    @else
        <section class="panel spaced-top" aria-labelledby="visual-compare-title">
            <div class="panel-header">
                <div>
                    <h2 id="visual-compare-title" class="panel-title">基準與最新截圖</h2>
                    @if ($latest !== null)
                        <p class="panel-description">
                            最新：{{ $latest->captured_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}・<span class="badge {{ $latest->statusBadgeClass() }}">{{ $latest->statusLabel() }}</span>
                            @if ($latest->difference_percent !== null)・差異 {{ $latest->difference_percent }}%@endif
                            @if ($setting->required_selector !== null)
                                ・必要元素：<span class="badge {{ $latest->selector_found === false ? 'badge-critical' : 'badge-completed' }}">{{ $latest->selector_found === false ? '找不到' : '正常顯示' }}</span>
                            @endif
                        </p>
                    @endif
                </div>
            </div>
            <div class="panel-body visual-compare-grid">
                <figure>
                    <figcaption>基準畫面@if ($baseline !== null)（{{ $baseline->captured_at->timezone('Asia/Taipei')->format('Y/n/j') }}）@endif</figcaption>
                    @if ($baseline?->path !== null)
                        <img src="{{ route('monitors.visual.image', [$monitor, $baseline->id, 'screenshot']) }}" alt="基準畫面截圖" loading="lazy">
                    @else
                        <p class="empty-copy">第一次截圖後會自動設為基準。</p>
                    @endif
                </figure>
                <figure>
                    <figcaption>{{ $latest?->diff_path !== null ? '最新截圖（紅色為變動區塊）' : '最新截圖' }}</figcaption>
                    @if ($latest?->path !== null)
                        <img src="{{ route('monitors.visual.image', [$monitor, $latest->id, $latest->diff_path !== null ? 'diff' : 'screenshot']) }}" alt="最新截圖" loading="lazy">
                        @if ($canManage && $baseline?->id !== $latest->id)
                            <form action="{{ route('monitors.visual.baseline', [$monitor, $latest->id]) }}" method="POST" class="spaced-top">
                                @csrf
                                <button class="button button-secondary button-small" type="submit">設為新的基準畫面</button>
                            </form>
                        @endif
                    @else
                        <p class="empty-copy">尚未截圖。</p>
                    @endif
                </figure>
            </div>
        </section>

        <section class="panel spaced-top" aria-labelledby="visual-history-title">
            <div class="panel-header">
                <h2 id="visual-history-title" class="panel-title">最近 30 次檢查</h2>
            </div>
            @if ($snapshots->isEmpty())
                <p class="empty-copy panel-body">尚無紀錄。</p>
            @else
                <div class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">截圖時間、結果、差異比例與表單檢查</caption>
                        <thead>
                            <tr><th scope="col">時間</th><th scope="col">結果</th><th scope="col" class="numeric">差異</th><th scope="col">必要元素</th><th scope="col">頁面表單數</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($snapshots as $snapshot)
                                <tr>
                                    <td>
                                        @if ($snapshot->path !== null)
                                            <a href="{{ route('monitors.visual.image', [$monitor, $snapshot->id, $snapshot->diff_path !== null ? 'diff' : 'screenshot']) }}" target="_blank" rel="noopener">{{ $snapshot->captured_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</a>
                                        @else
                                            {{ $snapshot->captured_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}
                                        @endif
                                    </td>
                                    <td><span class="badge {{ $snapshot->statusBadgeClass() }}">{{ $snapshot->statusLabel() }}</span>@if ($snapshot->error !== null)<span class="secondary-text">{{ $snapshot->error }}</span>@endif</td>
                                    <td class="numeric">{{ $snapshot->difference_percent !== null ? $snapshot->difference_percent.'%' : '—' }}</td>
                                    <td>{{ match ($snapshot->selector_found) { true => '正常', false => '找不到', default => '—' } }}</td>
                                    <td>{{ $snapshot->form_count ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
@endsection
