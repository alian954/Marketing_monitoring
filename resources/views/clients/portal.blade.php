@extends('layouts.app')

@section('title', $client->name.'｜客戶專區設定')

@section('content')
    @php
        $canManage = ! auth()->user()?->isReadOnlyWorkspaceMember();
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('dashboard') }}">總覽</a><span aria-hidden="true">/</span>
        <a href="{{ route('clients.index') }}">客戶</a><span aria-hidden="true">/</span>
        <span aria-current="page">客戶專區設定</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">{{ $client->name }}｜客戶專區</h1>
            <p class="page-description">邀請客戶聯絡人用 Email 一次性連結登入客戶專區（不需密碼），審核素材、確認已完成的工作，並下載報表分享中的報表快照。客戶只看得到自己公司的資料。</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('approvals.index', ['client_id' => $client->id]) }}">素材審核</a>
            <a class="button button-secondary" href="{{ route('portal.login') }}" target="_blank" rel="noopener">客戶專區登入頁</a>
        </div>
    </div>

    @if ($canManage)
        <section class="panel spaced-top" aria-labelledby="portal-invite-title">
            <div class="panel-header">
                <h2 id="portal-invite-title" class="panel-title">邀請聯絡人</h2>
            </div>
            <div class="panel-body">
                <form action="{{ route('clients.portal.contacts.store', $client) }}" method="POST" aria-labelledby="portal-invite-title">
                    @csrf
                    <div class="form-grid">
                        <div class="field-group">
                            <label class="field-label" for="portal-contact-name">姓名</label>
                            <input class="field-input{{ $errors->has('name') ? ' is-invalid' : '' }}" id="portal-contact-name" name="name" type="text" maxlength="80" value="{{ old('name') }}" required>
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="portal-contact-email">Email</label>
                            <input class="field-input{{ $errors->has('email') ? ' is-invalid' : '' }}" id="portal-contact-email" name="email" type="email" maxlength="255" value="{{ old('email') }}" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">寄出邀請</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="panel spaced-top" aria-labelledby="portal-brand-title">
            <div class="panel-header">
                <div>
                    <h2 id="portal-brand-title" class="panel-title">品牌名稱</h2>
                    <p class="panel-description">客戶專區與通知信顯示的名稱。留空時顯示「{{ config('app.name') }}」。</p>
                </div>
            </div>
            <div class="panel-body">
                <form action="{{ route('clients.portal.brand.update', $client) }}" method="POST" class="task-filter-form" aria-labelledby="portal-brand-title">
                    @csrf
                    @method('PATCH')
                    <label class="sr-only" for="portal-brand-name">品牌名稱</label>
                    <input class="field-input" id="portal-brand-name" name="portal_brand_name" type="text" maxlength="80" value="{{ old('portal_brand_name', $client->portal_brand_name) }}" placeholder="例：星火數位行銷">
                    <button class="button button-secondary button-small" type="submit">儲存</button>
                </form>
            </div>
        </section>
    @endif

    <section class="panel spaced-top" aria-labelledby="portal-contacts-title">
        <div class="panel-header">
            <h2 id="portal-contacts-title" class="panel-title">聯絡人</h2>
        </div>
        @if ($contacts->isEmpty())
            <p class="empty-copy panel-body">尚未邀請聯絡人。</p>
        @else
            <div class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">客戶專區聯絡人與最近登入時間</caption>
                    <thead>
                        <tr>
                            <th scope="col">姓名</th>
                            <th scope="col">Email</th>
                            <th scope="col">狀態</th>
                            <th scope="col">最近登入</th>
                            <th scope="col"><span class="sr-only">操作</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr>
                                <th scope="row">{{ $contact->name }}</th>
                                <td>{{ $contact->email }}</td>
                                <td>
                                    @if ($contact->isActive())
                                        <span class="badge badge-completed">可登入</span>
                                    @else
                                        <span class="badge badge-cancelled">已停用</span>
                                    @endif
                                </td>
                                <td>{{ $contact->last_login_at?->timezone('Asia/Taipei')->format('Y/n/j H:i') ?? '尚未登入' }}</td>
                                <td>
                                    @if ($canManage && $contact->isActive())
                                        <form action="{{ route('clients.portal.contacts.resend', [$client, $contact]) }}" method="POST" class="inline-form">
                                            @csrf
                                            <button class="button button-secondary button-small" type="submit" aria-label="重寄登入連結給 {{ $contact->name }}">重寄連結</button>
                                        </form>
                                        <form action="{{ route('clients.portal.contacts.destroy', [$client, $contact]) }}" method="POST" class="inline-form" data-confirm="確定停用 {{ $contact->name }} 的客戶專區權限？">
                                            @csrf
                                            @method('DELETE')
                                            <button class="button button-quiet button-small" type="submit" aria-label="停用 {{ $contact->name }}">停用</button>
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
@endsection
