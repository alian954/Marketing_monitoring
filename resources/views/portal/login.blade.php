<!doctype html>
<html lang="{{ \App\Services\AppLocale::htmlLang() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <title>客戶專區登入</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main class="login-page">
        <div class="login-wrap">
            <section class="login-card" aria-labelledby="portal-login-heading">
                <p class="eyebrow">客戶專區</p>
                <h1 id="portal-login-heading" class="login-heading">登入客戶專區</h1>
                <p class="login-description">輸入代理商邀請您使用的 Email，我們會寄送一次性登入連結，不需要密碼。</p>

                <x-flash-messages />

                <form action="{{ route('portal.login.send') }}" method="POST">
                    @csrf
                    <div class="login-fields">
                        <div class="field-group">
                            <label class="field-label" for="portal-email">電子郵件</label>
                            <input class="field-input @error('email') is-invalid @enderror" id="portal-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" required autofocus>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">寄送登入連結</button>
                    </div>
                </form>
            </section>
        </div>
    </main>
</body>
</html>
