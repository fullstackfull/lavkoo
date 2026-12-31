{{-- The phone the message arrives on: its lock screen, with the message as it lies there. $title, $text and $picture are what stands now; the fields named title, description
     and image are followed key by key (data-k-mirror), unless it is $written already. $note is said under it. --}}
<x-k.look class="k-lockscreen" :title="translate('as_it_arrives')" :note="$note ?? null">
    <div class="k-phone k-lockscreen__phone">
        <div class="k-phone__screen">
            <p class="k-lockscreen__clock" aria-hidden="true"><span>{{ \App\Services\SellerCenter\Moment::longDay(now()) }}</span><b data-k-clock>{{ now()->format('H:i') }}</b></p>
            <article class="k-ringing" data-k-ringing>
                <header class="k-ringing__head">
                    <svg viewBox="0 0 40 20" aria-hidden="true"><path d="M20 10c4-7 16-9 16 0s-12 7-16 0S4 1 4 10s12 7 16 0Z" fill="none" stroke="currentColor" stroke-width="3.4" /></svg>
                    <b>{{ getWebConfig(name: 'company_name') }}</b><span>{{ translate('now') }}</span>
                </header>
                <p class="k-ringing__title" dir="auto" @empty($written) data-k-mirror="title" @endempty>{{ $title ?? '' }}</p>
                <p class="k-ringing__text" dir="auto" @empty($written) data-k-mirror="description" @endempty>{{ $text ?? '' }}</p>
                <img class="k-ringing__picture" data-k-mirror-picture="image" src="{{ $picture ?? '' }}" alt="" @if (empty($picture)) hidden @endif>
            </article>
        </div>
    </div>
    {{ $slot ?? '' }}
</x-k.look>
