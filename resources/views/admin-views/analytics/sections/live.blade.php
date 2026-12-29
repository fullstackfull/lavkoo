{{-- Who is in the shop now. Nothing here comes from what was rolled up: "now" and "rolled up" exclude each other. The part is drawn anew by the feed every few seconds, by the same view that drew it first. --}}
@if (($data['live']['state'] ?? null) === 'not_installed')
    <section class="k-pane">@include('admin-views.analytics.sections._empty', ['state' => 'not_installed'])</section>
@else
    <div class="k-now" data-k-now data-k-failed="{{ translate('the_page_could_not_be_brought_up_to_date') }}" data-k-fresh="{{ translate('it_renews_itself') }}">
        @include('admin-views.analytics.partials._live-now', ['live' => $data['live']])
    </div>
    <p class="k-visits__else" role="status" data-k-now-state><span class="k-visits__beat" aria-hidden="true"></span> <span>{{ translate('it_renews_itself') }}</span></p>
@endif
