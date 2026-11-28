<h1>{{ __('確認訂閱 :title 的事件更新', ['title' => $statusPageTitle]) }}</h1>

<p>{{ __('請確認這個電子郵件信箱要接收公開狀態頁的服務異常與恢復通知。') }}</p>

<p><a href="{{ $confirmationUrl }}">{{ __('確認訂閱') }}</a></p>

<p>{{ __('連結將於 :time 到期。若你沒有提出訂閱要求，忽略此郵件即可。', ['time' => $expiresAt->format('Y-m-d H:i:s').' UTC']) }}</p>
