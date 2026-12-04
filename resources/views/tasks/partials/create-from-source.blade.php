@php $clientId = $client instanceof \App\Models\Client ? $client->getKey() : $client; @endphp
<form action="{{ route('tasks.from-source') }}" method="POST" class="inline-form">
    @csrf
    <input type="hidden" name="client_id" value="{{ $clientId }}">
    <input type="hidden" name="source_type" value="{{ $sourceType }}">
    <input type="hidden" name="source_id" value="{{ $sourceId }}">
    @isset($recommendation)
        <input type="hidden" name="recommendation" value="{{ $recommendation }}">
    @endisset
    <button class="button button-secondary button-small" type="submit" aria-label="建立任務：{{ \Illuminate\Support\Str::limit($label, 80) }}">建立任務</button>
</form>
