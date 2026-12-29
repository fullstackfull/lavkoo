@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
<section class="k-pane k-page">
    <p>{{ translate('requests_ready_to_be_sent_from_postman_the_keys_are_left_open_for_you_to_fill_in_and_nothing_of_this_shop_stands_in_them') }}</p>
    <ul class="k-papers">
        @foreach ([null, 'customer_app', 'vendor_app', 'delivery_app', 'partner'] as $audience)
            <li>
                <span class="k-papers__sheet" aria-hidden="true"><x-k.icon name="send" :size="22" /></span>
                <h2>{{ $audience ? Words::ofCaller(audience: $audience) : translate('the_whole_api') }}</h2>
                <p>{{ translate('endpoints') }}: <b class="k-num">{{ number_format($audience ? ($manifest['summary']['by_audience'][$audience] ?? 0) : $manifest['summary']['api']) }}</b></p>
                <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.developer.postman', array_filter(['audience' => $audience])) }}"><x-k.icon name="download" :size="15" /> {{ translate('download') }}</a>
            </li>
        @endforeach
    </ul>
</section>
