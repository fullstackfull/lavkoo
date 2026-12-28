{{-- The words of <x-media-guide> without its script and its style, for an answer that is put into a page which has them. --}}
@props(['guide', 'when' => null])
@php
    $filled = static fn (string $key, array $with): string => strtr(translate($key), array_combine(array_map(static fn (string $name): string => ':' . $name, array_keys($with)), array_values($with)));
    $versions = array_filter(['version_for_phones' => $guide->phone, 'version_for_the_app' => $guide->app]);
@endphp
<div {{ $attributes->class(['media-guide']) }} data-media-guide="{{ $guide->key }}" data-media-spec="{{ json_encode($guide->toArray()) }}" @if ($guide->crop) data-media-crop @endif @if ($when) data-media-when="{{ implode('|', (array) $when) }}" @endif>
    <p class="media-guide__line">
        @if ($guide->isDrawn())
            @if ($guide->ratio())<i class="media-guide__shape" style="width: {{ $guide->outline()[0] }}px; height: {{ $guide->outline()[1] }}px" aria-hidden="true"></i>@endif
            <strong><bdi dir="ltr">{{ $guide->size() }}</bdi></strong>
            <span>@if ($guide->ratio())<bdi dir="ltr">{{ $guide->ratio() }}</bdi>@else{{ translate('any_shape_fits') }}@endif</span>
        @endif
        <span><bdi dir="ltr">{{ $guide->formatsWords() }}</bdi></span>
        <span>{!! str_replace(':weight', '<bdi dir="ltr">' . e($guide->largestWords()) . '</bdi>', e(translate('picture_guidance_up_to'))) !!}</span>
    </p>
    <details class="media-guide__more">
        <summary>{{ translate('more_about_what_fits') }}</summary>
        <dl>
            <div><dt>{{ translate($guide->kind === 'film' ? 'film_guidance_for' : 'picture_guidance_for') }}</dt><dd>{{ translate($guide->for) }}</dd></div>
            @if ($guide->isDrawn())
                <div><dt>{{ translate('recommended_size') }}</dt><dd><bdi dir="ltr">{{ $guide->size() }}</bdi></dd></div>
                <div><dt>{{ translate('smallest_size_that_stays_sharp') }}</dt><dd><bdi dir="ltr">{{ $guide->least() }}</bdi></dd></div>
                <div><dt>{{ translate('picture_shape') }}</dt><dd>@if ($guide->ratio())<bdi dir="ltr">{{ $guide->ratio() }}</bdi>@else{{ translate('any_shape_fits') }}@endif</dd></div>
                <div><dt>{{ translate('how_the_picture_is_placed') }}</dt><dd>{{ translate(($guide->kind === 'film' ? 'film_place_' : 'place_') . $guide->fit) }}</dd></div>
            @endif
            <div><dt>{{ translate('formats_this_field_takes') }}</dt><dd><bdi dir="ltr">{{ $guide->formatsWords() }}</bdi></dd></div>
            @if ($guide->kind === 'picture')
                <div><dt>{{ translate('best_format') }}</dt><dd><bdi dir="ltr">{{ $guide->preferred() }}</bdi></dd></div>
                <div><dt>{{ translate('transparent_background') }}</dt><dd>{{ translate('transparency_' . $guide->transparent) }}</dd></div>
            @endif
            <div><dt>{{ translate('heaviest_file_this_field_takes') }}</dt><dd><bdi dir="ltr">{{ $guide->largestWords() }}</bdi></dd></div>
            @if ($guide->aim)
                <div><dt>{{ translate('weight_to_aim_for') }}</dt><dd><bdi dir="ltr">{{ $guide->aimWords() }}</bdi></dd></div>
            @endif
            @if ($guide->seconds)
                <div><dt>{{ translate('length_that_suits_this_place') }}</dt><dd>{{ $filled('up_to_so_many_seconds', ['seconds' => $guide->seconds]) }}</dd></div>
            @endif
            @if ($guide->safe)
                <div><dt>{{ translate('safe_part_of_the_picture') }}</dt><dd>{{ $filled('keep_what_matters_inside', ['width' => $guide->safe[0], 'height' => $guide->safe[1]]) }}</dd></div>
            @endif
            @foreach ($versions as $name => $version)
                <div><dt>{{ translate($name) }}</dt><dd><bdi dir="ltr">{{ pictureGuide($version)->size() }}</bdi></dd></div>
            @endforeach
        </dl>
    </details>
    <div class="media-guide__said" role="status" aria-live="polite"></div>
</div>
