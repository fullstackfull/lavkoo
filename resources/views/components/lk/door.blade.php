@props(['title', 'text' => null, 'object' => null, 'wide' => false, 'steps' => [], 'at' => 0])
{{-- A page one passes on the way into the account: the night before the gate, and the sheet that lies in its light. The gate opens as far as what the page asks for is written (areas/doors.js).
     `object`: a scene that hangs on the rings of the gate and falls away as it opens: the lock, where the way in has to be won back. `steps`: [[name, icon], …] with the place `at`, for an errand in several pages. --}}
@php
    // What the shop said went wrong is said here, in the sheet, and no longer as a message that flies over it.
    $said = collect(session('toastr::messages', []));
    $wrong = $said->where('type', 'error')->pluck('message')->unique();
    if ($wrong->isNotEmpty()) {
        session()->now('toastr::messages', $said->where('type', '!=', 'error')->values()->all());
    }
@endphp
@push('begins_at_night') 1 @endpush
<x-lk.area name="forms" script />
<x-lk.area name="doors" script />
<section {{ $attributes->class(['lk-door', 'is-wide' => $wide]) }} data-lk-door data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
    <div class="lk-door__night" data-lk-scheme="dark" data-lk-begins-at-night><div class="lk-door__garden"><x-lk.gate :object="$object" /></div></div>
    <div class="lk-door__sheet">
        @if ($steps !== [])
            <x-lk.road lying class="lk-door__steps" :stations="collect($steps)->map(fn (array $step, int $place) => ['name' => $step[0], 'icon' => $step[1], 'state' => $place < $at ? 'done' : ($place === $at ? 'now' : 'ahead')])->all()" />
        @endif
        <h1 class="lk-door__title">{{ $title }}</h1>
        @if ($text)<p class="lk-door__text">{{ $text }}</p>@endif
        <div class="lk-notice is-wrong lk-door__trouble" role="alert" data-lk-trouble data-many="{{ translate('you_have_tried_many_times_wait_a_minute_and_try_again') }}" data-old="{{ translate('this_page_stood_open_for_long_open_it_again') }}" @if ($wrong->isEmpty()) hidden @endif><x-lk.icon name="close-circle" /><p>{{ $wrong->implode(' ') }}</p></div>
        {{ $slot }}
    </div>
</section>
