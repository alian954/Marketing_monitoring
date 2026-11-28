<h1>{{ __(':client｜:title', ['client' => $clientName, 'title' => $reportTitle]) }}</h1>

<p>{{ __('報表期間：:period', ['period' => $periodLabel]) }}</p>

<p>{{ __('這是由 :brand 自動寄送的定期成效報表。線上報表可查看各活動的成效與前期變化，附件為同一份資料的 CSV 封存。', ['brand' => $brandName]) }}</p>

@if ($insightSummary !== null)
<h2>{{ __('本期重點') }}</h2>

<p>{{ $insightSummary }}</p>

<p>{{ __('完整的亮點、待注意事項與下期建議請見線上報表。') }}</p>
@endif

<p><a href="{{ $reportUrl }}">{{ __('查看線上報表') }}</a></p>

<p>{{ __('線上報表連結將於 :time（台北時間）到期。請勿轉寄此郵件給不應查看報表的人。', ['time' => $expiresAt->setTimezone(new DateTimeZone('Asia/Taipei'))->format('Y/n/j H:i')]) }}</p>
