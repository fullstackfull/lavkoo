@aware(['for', 'look' => 'pictures'])
@props(['value', 'scene' => null, 'more' => null])
@php $id = 'k-choice-' . $for . '-' . $value; @endphp
@if ($look === 'words')
    <label for="{{ $id }}"><input class="visually-hidden" type="radio" id="{{ $id }}" form="k-of-no-form" name="k-choice-{{ $for }}" value="{{ $value }}">{{ $slot }}</label>
@else
    <div {{ $attributes->merge(['class' => 'k-choice' . ($scene ? ' k-choice--pictured' : '')]) }}>
        @if ($scene)<x-k.scene :name="$scene" :height="76" />@endif
        <input class="form-check-input" type="radio" id="{{ $id }}" form="k-of-no-form" name="k-choice-{{ $for }}" value="{{ $value }}">
        <label for="{{ $id }}">{{ $slot }}</label>
        @if ($more)<p>{{ $more }}</p>@endif
    </div>
@endif
