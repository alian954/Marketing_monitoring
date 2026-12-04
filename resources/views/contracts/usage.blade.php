<span>本月工時 {{ rtrim(rtrim(number_format($usage['hours_used'], 2), '0'), '.') ?: '0' }}@if ($usage['hours_included'] !== null) / {{ rtrim(rtrim(number_format($usage['hours_included'], 1), '0'), '.') }} 小時（{{ $usage['hours_percent'] ?? 0 }}%）@else 小時@endif</span>
@if ($usage['hours_percent'] !== null && $usage['hours_percent'] > 100)<span class="badge badge-critical">超出時數</span>@endif
<span class="secondary-text">・報表 {{ $usage['reports_delivered'] }}@if ($usage['reports_included'] !== null) / {{ $usage['reports_included'] }}@endif 份・完成任務 {{ $usage['completed_tasks'] }} 項</span>
