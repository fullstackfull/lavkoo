@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
<section class="k-pane k-page">
    <p>{{ translate('the_whole_api_in_one_file_for_tools_that_write_code_or_tests_from_it_made_from_what_the_shop_really_answers') }}</p>
    <ul class="k-papers">
        @foreach ([null, 'customer_app', 'vendor_app', 'delivery_app', 'partner'] as $audience)
            <li>
                <span class="k-papers__sheet" aria-hidden="true">{ }</span>
                <h2>{{ $audience ? Words::ofCaller(audience: $audience) : translate('the_whole_api') }}</h2>
                <p>{{ translate('endpoints') }}: <b class="k-num">{{ number_format($audience ? ($manifest['summary']['by_audience'][$audience] ?? 0) : $manifest['summary']['api']) }}</b></p>
                @foreach (['json' => 'JSON', 'yaml' => 'YAML'] as $format => $name)
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.developer.openapi', array_filter(['format' => $format, 'audience' => $audience])) }}"><x-k.icon name="download" :size="15" /> {{ $name }}</a>
                @endforeach
            </li>
        @endforeach
    </ul>
</section>
