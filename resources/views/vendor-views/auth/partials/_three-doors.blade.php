{{-- A forgotten password: three doors one after the other. $at: the one the reader stands before. --}}
@php($doors = [1 => translate('who_are_you'), 2 => translate('the_code_we_sent'), 3 => translate('a_new_password')])
<ol class="k-entry__three" aria-label="{{ translate('door_number') }} {{ $at }}: {{ $doors[$at] }}">
    @foreach ($doors as $number => $name)
        <li @class(['is-behind' => $number < $at, 'is-here' => $number === $at])><i aria-hidden="true">@if ($number < $at)<x-k.icon name="check" :size="22" />@endif</i><span>{{ $name }}</span></li>
    @endforeach
</ol>
