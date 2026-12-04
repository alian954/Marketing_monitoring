@extends('layouts.app')

@section('title', '資料匯出與備份')

@section('content')
    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('team.index') }}">組織成員</a><span aria-hidden="true">/</span>
        <span aria-current="page">資料匯出與備份</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">資料匯出與備份</h1>
            <p class="page-description">下載工作區的客戶、監測項目、近一年事件、工作任務與留言、素材審核、合約、行銷成本、預算、行銷日曆、廣告異動、行銷警示、名單、商店訂單與客戶專區聯絡人，每類一個 CSV，打包成 ZIP。</p>
        </div>
    </div>

    <section class="panel spaced-top" aria-labelledby="data-export-title">
        <div class="panel-header">
            <h2 id="data-export-title" class="panel-title">下載完整匯出</h2>
        </div>
        <div class="panel-body">
            <ul class="insight-task-list">
                <li>不包含 API 金鑰、平台授權權杖、Webhook 簽章金鑰、密碼，以及任務附件與截圖檔案本身。</li>
                <li>每次匯出都會記錄在組織活動紀錄。檔案含有客戶個資，請妥善保管。</li>
                <li>誤刪的任務、審核與合約可在 <a href="{{ route('trash.index') }}">回收桶</a> 30 天內還原。</li>
                <li>需要刪除整個組織的資料時，請聯絡平台管理員，資料會依服務條款完整清除。</li>
            </ul>
            <form action="{{ route('team.data-export.download') }}" method="POST" class="spaced-top">
                @csrf
                <button class="button button-primary" type="submit">下載 ZIP</button>
            </form>
        </div>
    </section>
@endsection
