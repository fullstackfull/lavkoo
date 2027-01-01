{{-- The storage the company billed for no parcel, and who bears it. Expects $storage (the months that have a bill) and $standing. --}}
@php
    use App\Services\OperationalCosts\Support\Money;

    $placesPage = route('admin.fulfillment-providers.desk.places', [str_replace('_', '-', $standing->account->provider), $standing->account->id]);
    $written = static fn (Money $sum, string $currency): string => amountWithCode(amount: $sum->toFloat(), currencyCode: $currency);
    $shown = 5;
@endphp
<x-k.pane class="k-side-of-account k-beside k-stored" :title="translate('storage_of_the_account')">
    @if ($storage->isEmpty())
        <p class="k-note">{{ translate('no_storage_was_billed_this_month_or_the_last') }}</p>
    @endif
    @foreach ($storage as ['month' => $month, 'storage' => $one])
        <div>
            <h3 class="k-beside__name">{{ dateForItsReaders($month, 'M Y') }}</h3>
            <p><b class="k-num">{{ sideBySide(array_map($written, array_values($one->billed), array_keys($one->billed))) }}</b> {{ translate($one->isOver ? 'billed_for_the_month' : 'billed_so_far') }}</p>
            @if ($one->isShared())
                <p>{{ translate($one->way->labelKey()) }}@if ($one->ofGoods !== []) ({{ strtr(translate('counted_on_so_many_days'), [':count' => $one->daysCounted]) }})@endif</p>
                @foreach ($one->ofParcels ?: $one->ofGoods as $currency => $shares)
                    @foreach (array_filter([array_slice($shares, 0, $shown, true), array_slice($shares, $shown, null, true)]) as $part)
                        @unless ($loop->first)<details><summary>{{ translate('who_else_bears_it') }} (<span class="k-num">{{ count($part) }}</span>)</summary>@endunless
                        <ul>
                            @foreach ($part as $bearer => $share)
                                <li>@if ($one->ofParcels !== [])<a class="k-link" href="{{ route('admin.fulfillment-providers.fulfillments.show', $bearer) }}">{{ translate('shipment') }} <bdi class="k-num">{{ $bearer }}</bdi></a>@else<bdi class="k-num" dir="ltr">{{ $bearer }}</bdi>@endif <span class="k-num">{{ $written($share, $currency) }}</span></li>
                            @endforeach
                        </ul>
                        @unless ($loop->first)</details>@endunless
                    @endforeach
                @endforeach
            @else
                <p>{{ translate('it_is_shown_as_one_sum_because') }}: {{ translate($one->whyNotShared()) }}</p>
            @endif
        </div>
    @endforeach
    <x-k.button variant="link" :href="$placesPage">{{ translate('choose_how_storage_is_shared') }}</x-k.button>
</x-k.pane>
