<section class="k-pane k-page k-page--paging">
    <div>
        <h2>{{ translate('offset_counts_pages_not_entries') }}</h2>
        <p>{{ translate('read_total_size_to_know_when_the_last_page_is_reached') }}</p>
        <ol class="k-sheets" dir="ltr">
            @foreach ([1, 2, 3] as $page)
                <li><b>offset={{ $page }}</b><span class="k-num">{{ $page * 10 - 9 }} – {{ $page * 10 }}</span></li>
            @endforeach
        </ol>
    </div>
    @include('admin-views.telemetry.developer._code', ['code' => json_encode($data['envelope'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'language' => 'json', 'caption' => translate('limit_10_answers_like_this')])
</section>
<section class="k-pane k-reference">
    <h2>{{ translate('endpoints_that_answer_in_pages') }} <span class="k-num">{{ count($data['endpoints']) }}</span></h2>
    @forelse ($data['endpoints'] as $endpoint)
        @include('admin-views.telemetry.developer._endpoint-row', ['endpoint' => $endpoint])
    @empty
        <x-k.empty scene="search_none" :title="translate('none_was_found')" :text="translate('they_are_known_by_a_field_called_limit_offset_or_page')" />
    @endforelse
</section>
