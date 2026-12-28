{{-- What the list of the returns is narrowed by. --}}
<form action="{{ route('vendor.refund.index',['status' => request('status')])}}" method="GET">
    @if (requestString('search') !== '')<input type="hidden" name="search" value="{{ requestString('search') }}">@endif
    <div class="offcanvas-sidebar k-sheet k-asks" id="PendingRefundRequestFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="k-returns-asks-name">
            <header class="offcanvas-header">
                <h2 id="k-returns-asks-name">{{ translate('which_returns_do_you_want') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <div class="offcanvas-body">
                <section>
                    <h3>{{ translate('when_was_it_asked_for') }}</h3>
                    <div class="k-asks__period">
                        <label class="k-day"><span>{{ translate('From') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from_date" id="start-date-time" value="{{ requestString('from_date') }}" aria-label="{{ translate('from_date') }}"></label>
                        <label class="k-day"><span>{{ translate('To') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to_date" id="end-date-time" value="{{ requestString('to_date') }}" aria-label="{{ translate('to_date') }}"></label>
                    </div>
                </section>
            </div>
            <footer class="offcanvas-footer k-asks__end">
                <a class="k-btn k-btn--ghost" href="{{ route('vendor.refund.index',['status' => request('status')])}}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_the_returns') }}</button>
            </footer>
        </div>
    </div>
</form>
