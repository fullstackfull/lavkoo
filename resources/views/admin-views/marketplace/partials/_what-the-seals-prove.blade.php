<details class="k-unfold">
    <summary>{{ translate('what_the_seals_of_this_trail_prove_and_what_not') }}</summary>
    <p>{{ translate('what_the_seals_of_this_trail_prove') }}</p>
    <p>{{ translate('what_the_seals_of_this_trail_do_not_prove') }}</p>
    @if ($tie !== null)
        <p>{{ translate('the_newest_tie_of_the_trail') }}: {{ $tie->id }}, {{ dateForItsReaders($tie->created_at, 'j M Y') }}, <bdi dir="ltr">{{ $tie->seal }}</bdi></p>
    @else
        <p>{{ translate('no_night_has_tied_this_trail_yet') }}</p>
    @endif
</details>
