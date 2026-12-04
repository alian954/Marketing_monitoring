@extends('layouts.app')

@section('title', '成員功能權限')

@section('content')
    @php
        $customized = $membership->permissions !== null;
        $selected = old('permissions', $membership->permissions ?? array_keys($permissions));
        $selected = is_array($selected) ? $selected : [];
    @endphp

    <div class="breadcrumbs" aria-label="頁面導覽">
        <a href="{{ route('team.index') }}">組織成員</a><span aria-hidden="true">/</span>
        <span aria-current="page">功能權限</span>
    </div>

    <div class="page-heading">
        <div class="heading-copy">
            <h1 class="page-title">調整功能權限</h1>
            <p class="page-description">{{ $membership->memberUser->name }} · {{ $membership->memberUser->email }}。可編輯成員預設可使用全部功能；自訂後只能修改勾選的功能，其他功能維持唯讀。「合約與財務」沒有勾選時連頁面也看不到。</p>
        </div>
    </div>

    @if ($membership->role !== \App\Models\WorkspaceMembership::ROLE_EDITOR)
        <div class="alert alert-warning spaced-top" role="status"><p>此成員目前是唯讀權限，功能權限只會在改為「可編輯」後生效。</p></div>
    @endif

    <section class="panel spaced-top" aria-labelledby="member-permissions-title">
        <div class="panel-header">
            <h2 id="member-permissions-title" class="panel-title">可使用的功能</h2>
        </div>
        <div class="panel-body">
            <form action="{{ route('team.members.permissions.update', $membership) }}" method="POST" class="workspace-access-form" aria-labelledby="member-permissions-title">
                @csrf
                @method('PATCH')
                <fieldset class="workspace-client-scope-fieldset">
                    <legend class="field-label">設定方式</legend>
                    <div class="workspace-role-options">
                        <label class="workspace-role-option" for="member-permissions-all">
                            <input id="member-permissions-all" name="mode" type="radio" value="all" required @checked(old('mode', $customized ? 'custom' : 'all') === 'all')>
                            <span><strong>全部功能</strong><span class="secondary-text">新增的功能也會自動開放</span></span>
                        </label>
                        <label class="workspace-role-option" for="member-permissions-custom">
                            <input id="member-permissions-custom" name="mode" type="radio" value="custom" @checked(old('mode', $customized ? 'custom' : 'all') === 'custom')>
                            <span><strong>自訂</strong><span class="secondary-text">只開放下方勾選的功能</span></span>
                        </label>
                    </div>
                    <fieldset class="workspace-client-options">
                        <legend class="sr-only">開放的功能</legend>
                        @foreach ($permissions as $permission => $definition)
                            <label class="workspace-role-option" for="member-permission-{{ $permission }}">
                                <input id="member-permission-{{ $permission }}" name="permissions[]" type="checkbox" value="{{ $permission }}" @checked(in_array($permission, $selected, true))>
                                <span><strong>{{ $definition['label'] }}</strong><span class="secondary-text">{{ $definition['description'] }}</span></span>
                            </label>
                        @endforeach
                    </fieldset>
                </fieldset>
                <div class="row-actions">
                    <button class="button button-primary" type="submit">儲存權限</button>
                    <a class="button button-secondary" href="{{ route('team.index') }}">取消</a>
                </div>
            </form>
        </div>
    </section>
@endsection
