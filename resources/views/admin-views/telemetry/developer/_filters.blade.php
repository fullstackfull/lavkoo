@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Each list is counted among what the other lists leave, so nothing is offered that would find nothing. --}}
@php
    $named = [
        'method' => [translate('method'), static fn (string $value): string => $value],
        'audience' => [translate('who_calls_it'), static fn (string $value): string => Words::ofCaller(audience: $value)],
        'version' => [translate('version'), static fn (string $value): string => $value === 'unversioned' ? translate('without_a_version') : $value],
        'group' => [translate('part_of_the_shop'), static fn (string $value): string => Words::nameOfGroup(group: $value)],
    ];
    $asked = array_filter(request()->only(['search', 'method', 'audience', 'version', 'group', 'auth']));
@endphp
<form class="k-seek" method="GET" action="{{ url()->current() }}" role="search" data-k-sends-itself>
    <label class="k-seek__words">
        <x-k.icon name="search" :size="18" />
        <input type="search" name="search" class="form-control" value="{{ $data['filters']['search'] ?? '' }}" placeholder="{{ translate('part_of_an_address_or_a_name') }}" aria-label="{{ translate('part_of_an_address_or_a_name') }}" autocomplete="off">
    </label>
    @foreach ($named as $field => [$label, $say])
        @if ((count($data['facets'][$field] ?? []) > 1 || isset($asked[$field])) && !($field === 'audience' && $section !== 'explorer'))
            <select name="{{ $field }}" class="form-control form-select" aria-label="{{ $label }}">
                <option value="">{{ $label }}</option>
                @foreach ($data['facets'][$field] as $value => $count)
                    <option value="{{ $value }}" @selected(($data['filters'][$field] ?? null) === (string) $value)>{{ $say((string) $value) }} ({{ $count }})</option>
                @endforeach
            </select>
        @endif
    @endforeach
    <select name="auth" class="form-control form-select" aria-label="{{ translate('key') }}">
        <option value="">{{ translate('with_a_key_or_without') }}</option>
        <option value="required" @selected(($data['filters']['auth'] ?? null) === 'required')>{{ translate('only_with_a_key') }}</option>
        <option value="public" @selected(($data['filters']['auth'] ?? null) === 'public')>{{ translate('open_to_everybody') }}</option>
    </select>
    <button type="submit" class="k-btn k-btn--ghost k-btn--sm">{{ translate('search') }}</button>
    @if ($asked)<a class="k-btn k-btn--ghost k-btn--sm" href="{{ url()->current() }}">{{ translate('clear') }}</a>@endif
</form>
