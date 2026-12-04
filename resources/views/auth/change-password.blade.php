@extends('layouts.app')

@section('title', __('帳戶安全'))

@section('content')
    <div class="page-heading">
        <div class="heading-copy">
            <p class="eyebrow">{{ __('帳戶安全') }}</p>
            <h1 class="page-title">{{ __('登入密碼與雙因素驗證') }}</h1>
            <p class="page-description">{{ __('更新登入密碼，或啟用驗證器 App 的第二道登入驗證。') }}</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="change-password-title">
        <div class="panel-header">
            <div>
                <h2 id="change-password-title" class="panel-title">{{ __('更新密碼') }}</h2>
                <p class="panel-description">{{ __('新密碼需為 12 至 200 個字元，且需與目前密碼不同。') }}</p>
            </div>
        </div>

        <div class="panel-body">
            <form action="{{ route('account.password.update') }}" method="POST" class="account-password-form" aria-labelledby="change-password-title">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="field-group">
                        <label class="field-label" for="current_password">{{ __('目前密碼') }}</label>
                        <input
                            class="field-input @error('current_password') is-invalid @enderror"
                            id="current_password"
                            name="current_password"
                            type="password"
                            autocomplete="current-password"
                            maxlength="200"
                            required
                            @if ($errors->has('current_password')) aria-invalid="true" aria-describedby="current-password-error" @endif
                        >
                        @error('current_password')
                            <p id="current-password-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="password">{{ __('新密碼') }}</label>
                        <p id="password-help" class="field-help">{{ __('至少 12 個字元，且需與目前密碼不同。') }}</p>
                        <input
                            class="field-input @error('password') is-invalid @enderror"
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="new-password"
                            minlength="12"
                            maxlength="200"
                            required
                            @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-help password-error" @else aria-describedby="password-help" @endif
                        >
                        @error('password')
                            <p id="password-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="password_confirmation">{{ __('再次輸入新密碼') }}</label>
                        <input
                            class="field-input @error('password') is-invalid @enderror"
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            minlength="12"
                            maxlength="200"
                            required
                            @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-confirmation-error" @endif
                        >
                        @error('password')
                            <p id="password-confirmation-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-actions">
                    <button class="button button-primary" type="submit">{{ __('儲存新密碼') }}</button>
                </div>
            </form>
        </div>
    </section>

    <section class="panel spaced-top" aria-labelledby="account-locale-title">
        <div class="panel-header">
            <div>
                <h2 id="account-locale-title" class="panel-title">{{ __('介面語言') }}</h2>
                <p class="panel-description">{{ __('只影響你自己看到的介面與寄給你的通知。給客戶的分享報表與狀態頁語言，請在各自的設定中選擇。') }}</p>
            </div>
        </div>

        <div class="panel-body">
            <form action="{{ route('account.locale.update') }}" method="POST" aria-labelledby="account-locale-title">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="field-group">
                        <label class="field-label" for="account-locale">{{ __('語言') }}</label>
                        <select class="field-select @error('locale') is-invalid @enderror" id="account-locale" name="locale" @if ($errors->has('locale')) aria-invalid="true" aria-describedby="account-locale-error" @endif>
                            @foreach (\App\Services\AppLocale::LABELS as $localeCode => $localeLabel)
                                <option value="{{ $localeCode }}" lang="{{ \App\Services\AppLocale::htmlLang($localeCode) }}" @selected(app()->getLocale() === $localeCode)>{{ $localeLabel }}</option>
                            @endforeach
                        </select>
                        @error('locale')
                            <p id="account-locale-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-actions">
                    <button class="button button-primary" type="submit">{{ __('儲存語言') }}</button>
                </div>
            </form>
        </div>
    </section>

    @include('auth.two-factor._settings')
    @isset($loginEvents)
        <section class="panel spaced-top" aria-labelledby="login-history-title">
            <div class="panel-header">
                <div>
                    <h2 id="login-history-title" class="panel-title">{{ __('最近登入紀錄') }}</h2>
                    <p class="panel-description">{{ __('最近 20 次登入與密碼錯誤的嘗試。若看到不認得的登入，請立即變更密碼並啟用雙因素驗證。') }}</p>
                </div>
            </div>
            @if ($loginEvents->isEmpty())
                <p class="empty-copy panel-body">{{ __('尚無紀錄。') }}</p>
            @else
                <div class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">{{ __('登入時間、結果、IP 位址與裝置') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ __('時間') }}</th>
                                <th scope="col">{{ __('結果') }}</th>
                                <th scope="col">IP</th>
                                <th scope="col">{{ __('裝置') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($loginEvents as $loginEvent)
                                <tr>
                                    <td><time datetime="{{ $loginEvent->created_at->toIso8601String() }}">{{ $loginEvent->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time></td>
                                    <td><span class="badge {{ $loginEvent->succeeded ? 'badge-completed' : 'badge-critical' }}">{{ $loginEvent->succeeded ? __('登入成功') : __('密碼錯誤') }}</span></td>
                                    <td>{{ $loginEvent->ip_address ?? '—' }}</td>
                                    <td>{{ $loginEvent->deviceLabel() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endisset
@endsection
