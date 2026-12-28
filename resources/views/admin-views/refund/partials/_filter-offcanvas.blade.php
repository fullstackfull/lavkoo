{{-- What the list of the refunds is narrowed by. --}}
@php($soldBy = in_array(request('type'), ['admin', 'seller'], true) ? request('type') : '')
<form action="{{ route('admin.refund-section.refund.list',['status' => request('status')])}}" method="GET">
    @if (requestString('searchValue') !== '')<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="PendingRefundRequestFilter" aria-labelledby="PendingRefundRequestFilterLabel">
        <header class="offcanvas-header">
            <h2 id="PendingRefundRequestFilterLabel">{{ translate('which_requests_do_you_want') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            <section>
                <h3 id="k-refunds-sold-by">{{ translate('who_sold_it') }}</h3>
                <div class="k-asks__chips" role="group" aria-labelledby="k-refunds-sold-by">
                    @foreach (['' => translate('all'), 'admin' => translate('inhouse_Requests'), 'seller' => translate('vendor_Requests')] as $type => $name)
                        <label><input type="radio" name="type" value="{{ $type }}" @checked($soldBy === $type)><span>{{ $name }}</span></label>
                    @endforeach
                </div>
            </section>
            <section>
                <h3>{{ translate('when_was_it_asked_for') }}</h3>
                <div class="k-asks__period">
                    <label class="k-day"><span>{{ translate('From') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from_date" id="start-date-time" value="{{ requestString('from_date') }}" aria-label="{{ translate('Start_Date') }}"></label>
                    <label class="k-day"><span>{{ translate('To') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to_date" id="end-date-time" value="{{ requestString('to_date') }}" aria-label="{{ translate('End_Date') }}"></label>
                </div>
            </section>
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <a class="k-btn k-btn--ghost" href="{{ route('admin.refund-section.refund.list',['status' => request('status')])}}">{{ translate('clear_all') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('show_the_requests') }}</button>
        </footer>
    </div>
</form>
