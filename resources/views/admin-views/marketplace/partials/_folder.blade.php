{{-- The folder of one shop: every kind of paper has its place, also the one that was never sent. $folder: a folder of VerificationFolders. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $markOf = ['verified' => 'done', 'not_required' => 'done', 'pending' => 'now', 'rejected' => 'bad', 'unverified' => 'none'];
@endphp
<section class="k-folder">
    <header>
        @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$folder->seller_id] ?? null, 'id' => $folder->seller_id])
        <p class="k-folder__standing">
            @foreach ($folder->standing as $market => $standing)
                <span class="is-{{ $markOf[$standing] ?? 'none' }}"><i aria-hidden="true"></i>{{ $market === '' ? '' : StorefrontChoice::nameOf(country: $market) . ' · ' }}{{ translate($standing) }}</span>
            @endforeach
        </p>
    </header>
    <ol>
        @foreach ($folder->places as $place)
            @if ($place['papers']->isEmpty())
                <li class="k-proof is-missing"><div class="k-proof__sheet"><span>{{ translate('not_sent_yet') }}</span></div><h3>{{ translate($place['type']) }}</h3></li>
            @else
                @include('admin-views.marketplace.partials._paper-of-a-shop', ['doc' => $place['papers']->first(), 'before' => $place['papers']->skip(1)])
            @endif
        @endforeach
    </ol>
</section>
