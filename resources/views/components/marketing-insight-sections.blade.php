@props(['sections'])

<p class="insight-summary">{{ $sections['summary'] }}</p>
<div class="insight-grid">
    <div>
        <h3 class="insight-heading">{{ __('表現亮點') }}</h3>
        <ul class="insight-list">
            @foreach ($sections['highlights'] as $item)<li>{{ $item }}</li>@endforeach
        </ul>
    </div>
    <div>
        <h3 class="insight-heading">{{ __('需要注意') }}</h3>
        <ul class="insight-list">
            @foreach ($sections['issues'] as $issue)<li><strong>{{ $issue['title'] }}</strong>{{ __('：') }}{{ $issue['detail'] }}</li>@endforeach
        </ul>
    </div>
    <div>
        <h3 class="insight-heading">{{ __('下期建議') }}</h3>
        <ul class="insight-list">
            @foreach ($sections['recommendations'] as $item)<li>{{ $item }}</li>@endforeach
        </ul>
    </div>
</div>
