<h1>{{ $heading }}</h1>

@foreach ($lines as $line)
<p>{{ $line }}</p>
@endforeach

@if ($actionUrl !== null)
<p><a href="{{ $actionUrl }}">{{ $actionLabel ?? $actionUrl }}</a></p>
@endif

@if ($footer !== null)
<p>{{ $footer }}</p>
@endif
