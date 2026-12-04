<!doctype html>
<html lang="{{ \App\Services\AppLocale::htmlLang() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', '客戶專區') · {{ $brandName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#main-content">跳至主要內容</a>
    <div class="app-shell">
        <header class="site-header">
            <div class="header-inner">
                <a class="brand" href="{{ route('portal.home') }}" aria-label="{{ $brandName }} 客戶專區首頁">
                    <span class="brand-mark" aria-hidden="true">{{ mb_substr($brandName, 0, 1) }}</span>
                    <span class="brand-name">{{ $brandName }}</span>
                </a>
                <nav class="primary-nav" aria-label="客戶專區導覽">
                    <a class="nav-link" href="{{ route('portal.home') }}" @if (request()->routeIs('portal.home')) aria-current="page" @endif>{{ $portalClient->name }}｜客戶專區</a>
                </nav>
                <div class="user-actions">
                    <span class="account-label">{{ $portalContact->name }}</span>
                    <form class="logout-form" action="{{ route('portal.logout') }}" method="POST">
                        @csrf
                        <button class="logout-button" type="submit">登出</button>
                    </form>
                </div>
            </div>
        </header>

        <main id="main-content" class="page-shell">
            <x-flash-messages />
            @yield('content')
        </main>
    </div>
</body>
</html>
