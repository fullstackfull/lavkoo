{{-- What becomes of the product once it is saved: a short road from the shop's hand to its window. $saving: App\Services\Catalog\WhatSavingDoes. --}}
@php
    use App\Services\Catalog\WhatSavingDoes;
    use App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt;

    $roads = [
        WhatSavingDoes::LOOKED_AT => ['it_goes_to_the_platform_and_no_customer_sees_it_before_it_is_approved', ['you_save_it', 'the_platform_looks_at_it', 'you_show_it_from_your_list']],
        WhatSavingDoes::KEPT_ASIDE => ['nobody_has_to_approve_it_it_is_kept_hidden_until_you_show_it', ['you_save_it', 'you_show_it_from_your_list']],
        WhatSavingDoes::AT_ONCE => ['your_customers_see_the_change_as_soon_as_you_save', ['you_save_it', 'your_customers_see_it']],
        WhatSavingDoes::STILL_WAITS => ['the_platform_is_looking_at_it_and_sees_it_as_you_save_it_now', ['you_save_it', 'the_platform_looks_at_it', 'you_show_it_from_your_list']],
        WhatSavingDoes::GOES_BACK => ['it_goes_back_to_the_platform_for_another_look', ['you_save_it', 'the_platform_looks_at_it', 'you_show_it_from_your_list']],
    ];
    $shown = $saving['alsoLookedAt'] === [] ? [$saving['state']] : array_unique([$saving['state'], WhatSavingDoes::LOOKED_AT]);
@endphp
<section class="k-then" @if (count($shown) > 1) data-k-then="{{ json_encode($saving['alsoLookedAt']) }}" @endif>
    <h2>{{ translate('what_happens_after_you_save') }}</h2>
    @foreach ($shown as $state)
        <div data-k-road-of="{{ $state }}" @if ($state !== $saving['state']) hidden @endif>
            <ol class="k-then__road" aria-hidden="true">
                @foreach ($roads[$state][1] as $station)
                    <li @class(['is-theirs' => $station === 'the_platform_looks_at_it'])><span>{{ translate($station) }}</span></li>
                @endforeach
            </ol>
            <p>{{ translate($roads[$state][0]) }}</p>
        </div>
    @endforeach
    @if (!empty($saving['partsLookedAt']))
        <p class="k-then__also">{{ translate('these_wait_for_the_platform_when_you_change_them_customers_see_the_old_ones_until_then') }}: {{ sideBySide(array_values(array_intersect_key(TheChangeAsItsSellerReadsIt::words(), array_flip($saving['partsLookedAt'])))) }}</p>
    @endif
    @if ($saving['deliveryWaits'])
        <p class="k-then__also">{{ translate('a_new_shipping_cost_waits_for_the_platform_the_old_one_counts_until_then') }}</p>
    @endif
</section>
