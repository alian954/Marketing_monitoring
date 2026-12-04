<!doctype html>
<html lang="{{ \App\Services\AppLocale::htmlLang() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <title>確認登入客戶專區</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="login-page">
        <div class="login-wrap">
            <section class="login-card" aria-labelledby="portal-confirm-heading">
                <p class="eyebrow">客戶專區</p>
                <h1 id="portal-confirm-heading" class="login-heading">{{ $isValid ? '確認登入' : '連結已失效' }}</h1>
                @if ($isValid)
                    <p class="login-description">按下按鈕即可登入。此連結只能使用一次。</p>
                    <form action="{{ route('portal.login.token.consume', $token) }}" method="POST">
                        @csrf
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">登入客戶專區</button>
                        </div>
                    </form>
                @else
                    <p class="login-description">登入連結已過期或已使用。請重新取得登入連結。</p>
                    <p><a class="button button-secondary" href="{{ route('portal.login') }}">重新取得登入連結</a></p>
                @endif
            </section>
        </div>
    </main>
</body>
</html>
