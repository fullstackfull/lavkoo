{{-- The links of one person. Pass $links, $coupons, $figures and $choices; $turn makes the address that stops one, for the administration. --}}
@php
    use App\Models\Profile\ProfileLink;
    use App\Services\Profiles\Credit\ProfileLinks;

    $__links = app(ProfileLinks::class);
    $__names = $__links->namesOf($links);
    $__say = static fn (int|string|null $figure): string => match (true) {
        $figure === null => '',
        $figure === 'kept' => translate('kept_back'),
        $figure === 'few' => translate('fewer_than') . ' ' . $figures['least'],
        default => number_format($figure),
    };
@endphp
@if ($links->isEmpty())
    <x-k.empty icon="link" :title="translate('no_link_yet')" :text="translate('make_a_link_and_put_it_in_a_story_or_a_film')" />
@endif
<ul class="k-people__shared">
    @foreach ($links as $link)
        @php $__address = $__links->shortAddress($link); @endphp
        <li @class(['is-stopped' => !$link->is_active])>
            <details>
                <summary>
                    <span><b><bdi>{{ $__names[$link->id] }}</bdi></b><small><bdi dir="ltr">{{ preg_replace('~^https?://~', '', $__address) }}</bdi></small></span>
                    <dl>
                        <div><dt>{{ translate('opened') }}</dt><dd>{{ $__say($figures['links'][$link->id]['openings']) }}</dd></div>
                        <div><dt>{{ translate('orders') }}</dt><dd>{{ $__say($figures['links'][$link->id]['orders']) }}</dd></div>
                    </dl>
                    <x-k.icon name="chevron-down" :size="17" />
                </summary>
                <div class="k-people__square">
                    {!! $__links->square($link) !!}
                    <div>
                        <p>{{ $link->is_active ? translate('put_it_in_a_story_or_print_the_square_on_paper') : translate('this_link_is_stopped_it_still_opens_the_page_and_counts_for_nobody') }}</p>
                        <small>{{ translate('made_on') }} <bdi>{{ dateForItsReaders($link->created_at, 'j F Y') }}</bdi></small>
                        @isset($turn)
                            <form method="post" action="{{ $turn($link) }}">
                                @csrf
                                <input type="hidden" name="is_active" value="{{ (int) !$link->is_active }}">
                                <button class="k-btn k-btn--ghost" @if ($link->is_active) data-k-sure="{{ translate('this_link_counts_for_nobody_any_more_question') }}" @endif>{{ $link->is_active ? translate('stop_this_link') : translate('let_it_count_again') }}</button>
                            </form>
                        @endisset
                    </div>
                </div>
            </details>
            <button type="button" class="k-btn k-btn--secondary" data-k-copy="{{ $__address }}" data-k-copied="{{ translate('copied_successfully') }}" aria-label="{{ translate('copy') }}: {{ $__names[$link->id] }}"><x-k.icon name="copy" :size="16" /> <span>{{ translate('copy') }}</span></button>
            <a class="k-round" href="{{ $__address }}" data-k-share data-k-beside-copy aria-label="{{ translate('share') }}: {{ $__names[$link->id] }}" data-k-tip="{{ translate('share') }}"><x-k.icon name="send" :size="17" /></a>
        </li>
    @endforeach
</ul>
