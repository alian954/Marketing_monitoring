@props(['id', 'label' => '報表語言', 'selected' => null, 'error' => null, 'help' => null])

@php
    $selectedLocale = \App\Services\AppLocale::normalize($selected);
    $describedBy = trim(($help !== null ? $id.'-help' : '').($error !== null ? ' '.$id.'-error' : ''));
@endphp

<div class="field-group">
    <label class="field-label" for="{{ $id }}">{{ __($label) }}</label>
    <select class="field-select{{ $error !== null ? ' is-invalid' : '' }}" id="{{ $id }}" name="locale" required @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @if ($error !== null) aria-invalid="true" @endif>
        @foreach (\App\Services\AppLocale::LABELS as $localeCode => $localeLabel)
            <option value="{{ $localeCode }}" lang="{{ \App\Services\AppLocale::htmlLang($localeCode) }}" @selected($selectedLocale === $localeCode)>{{ $localeLabel }}</option>
        @endforeach
    </select>
    @if ($help !== null)<p id="{{ $id }}-help" class="field-help">{{ $help }}</p>@endif
    @if ($error !== null)<p id="{{ $id }}-error" class="field-error" role="alert">{{ $error }}</p>@endif
</div>
