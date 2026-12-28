@extends('layouts.admin.app')

@section('title', translate('vendor_List'))

@section('content')
    @php
        use App\Services\Vendor\ShopsByTheirDoor;

        $door = in_array(requestString('door'), ShopsByTheirDoor::ALL, true) ? requestString('door') : null;
        $asTable = requestString('look') === 'table';
        $currentFilters = ['searchValue' => request('searchValue'), 'sort_by' => request('sort_by'), 'door' => $door, 'look' => $asTable ? 'table' : null];
        $kept = array_filter($currentFilters, fn ($value) => is_string($value) && $value !== '');
        $with = fn (array $changed): string => route('admin.vendors.vendor-list', array_filter(array_merge($kept, $changed)));
        $sortOptions = [
            'latest'         => translate('latest'),
            'oldest'         => translate('oldest'),
            'most-favorite'  => translate('Most_Favorite'),
            'orders_count'   => translate('orders_count'),
        ];
        $activeSort = request('sort_by');
        $doorNames = [
            ShopsByTheirDoor::WAITING => translate('they_wait_for_approval'),
            ShopsByTheirDoor::OPEN => translate('they_are_open'),
            ShopsByTheirDoor::AWAY => translate('closed_for_a_while'),
            ShopsByTheirDoor::STOPPED => translate('they_are_stopped'),
            ShopsByTheirDoor::REFUSED => translate('they_were_refused'),
        ];
    @endphp
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_shops_of_the_platform')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.vendors.export', array_filter(['searchValue' => requestString('searchValue'), 'door' => $door]))">
                    {{ translate('export') }}
                </x-k.button>
                <x-k.button variant="primary" icon="plus" :href="route('admin.vendors.add')">
                    {{ translate('add_new_Vendor') }}
                </x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.data-view class="k-shops" :selectable="true"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('shop_vendor_phone_or_email')">

            <x-slot:quick>
                <a class="k-quick" href="{{ $with(['door' => null]) }}" @if (!$door) aria-current="true" @endif>{{ translate('all') }} <span class="k-num">{{ number_format($doors['all']) }}</span></a>
                @foreach ($doorNames as $name => $label)
                    @if ($doors[$name] > 0 || $door === $name)
                        <a @class(['k-quick', 'is-asking' => $name === ShopsByTheirDoor::WAITING]) href="{{ $with(['door' => $name]) }}" @if ($door === $name) aria-current="true" @endif>{{ $label }} <span class="k-num">{{ number_format($doors[$name]) }}</span></a>
                    @endif
                @endforeach
            </x-slot:quick>

            <x-slot:actions>
                <nav class="k-segments k-shops__look" data-k-segments aria-label="{{ translate('how_they_are_shown') }}">
                    <a href="{{ $with(['look' => null]) }}" @if (!$asTable) aria-current="true" @endif title="{{ translate('as_a_street') }}" aria-label="{{ translate('as_a_street') }}"><x-k.icon name="store" :size="17" /></a>
                    <a href="{{ $with(['look' => 'table']) }}" @if ($asTable) aria-current="true" @endif title="{{ translate('table') }}" aria-label="{{ translate('table') }}"><x-k.icon name="table" :size="17" /></a>
                </nav>
            </x-slot:actions>

            <x-slot:bulk>
                <x-k.button variant="secondary" size="sm" icon="check" data-k-bulk-status="approved">
                    {{ translate('approve') }}
                </x-k.button>
                <x-k.button variant="secondary" size="sm" icon="pause" data-k-bulk-status="suspended">
                    {{ translate('suspend') }}
                </x-k.button>
                <x-k.button variant="danger" size="sm" icon="close" data-k-bulk-status="rejected">
                    {{ translate('reject') }}
                </x-k.button>
                <span class="k-shops__told">{{ translate('each_vendor_is_emailed_and_suspending_ends_their_session') }}</span>
            </x-slot:bulk>

            @if ($vendors->total() > 0)
                <div class="k-shops__order">
                    <label class="k-shops__all"><input type="checkbox" data-k-select-all> {{ translate('select_all_on_this_page') }}</label>
                    <nav aria-label="{{ translate('sort_by') }}">
                        <span>{{ translate('sort_by') }}</span>
                        @foreach ($sortOptions as $value => $label)
                            <a href="{{ $with(['sort_by' => $activeSort === $value ? null : $value]) }}" @if ($activeSort === $value) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </nav>
                </div>
                @includeWhen(!$asTable, 'admin-views.vendor.partials._street')
                @includeWhen($asTable, 'admin-views.vendor.partials._ledger-of-shops')
            @else
                <x-k.empty :scene="$kept ? 'search_none' : 'door'" :title="translate('no_vendor_found')"
                           :text="request('searchValue') ? translate('no_vendor_matches_your_search') : ($door ? translate('no_shop_stands_like_this_now') : translate('the_first_shop_gets_its_front_here'))">
                    <x-slot:action>
                        @if ($kept)<x-k.button variant="secondary" :href="route('admin.vendors.vendor-list')">{{ translate('clear_all') }}</x-k.button>@endif
                        <x-k.button variant="primary" icon="plus" :href="route('admin.vendors.add')">
                            {{ translate('add_new_Vendor') }}
                        </x-k.button>
                    </x-slot:action>
                </x-k.empty>
            @endif

            @if ($vendors->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $vendors->firstItem() }}–{{ $vendors->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $vendors->total() }}</span>
                    </span>
                    <div>{!! $vendors->appends($currentFilters)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection

@push('script')
    <script>
        "use strict";
        (function () {
            var view = document.querySelector('[data-k-selectable]');
            if (!view) return;

            var endpoint = @json(route('admin.vendors.bulk-status'));
            var csrf = document.querySelector('meta[name="csrf-token"]');
            var labels = {
                vendors: @json(translate('vendors')),
                notice: @json(translate('each_vendor_is_emailed_and_suspending_ends_their_session')),
                working: @json(translate('updating_vendors')),
                failed: @json(translate('could_not_update_the_vendors')),
                skipped: @json(translate('skipped')),
                yes: @json(translate('confirm')),
                no: @json(translate('cancel')),
            };

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-status]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;
                // Suspending logs the vendor out and emails them, so both consequences are
                // named before it happens.
                Swal.fire({
                    title: trigger.textContent.trim(),
                    text: labels.vendors + ': ' + ids.length + '. ' + labels.notice + '.',
                    type: 'warning',
                    showCancelButton: true,
                    confirmButtonText: labels.yes,
                    cancelButtonText: labels.no,
                    reverseButtons: true,
                }).then(function (answer) { if (answer.value) decide(trigger, ids); });
            });

            function decide(trigger, ids) {
                trigger.disabled = true;
                Kohl.toast({title: labels.working, duration: 2000});

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                    },
                    body: JSON.stringify({ids: ids, status: trigger.getAttribute('data-k-bulk-status')})
                })
                    .then(function (response) { return response.json(); })
                    .then(function (body) {
                        var skipped = body.skipped || [];
                        Kohl.toast({
                            title: body.message || labels.failed,
                            text: skipped.length
                                ? labels.skipped + ': #' + skipped.map(function (s) { return s.id; }).join(', #')
                                : null,
                            tone: body.status === 1 ? (skipped.length ? 'warning' : 'success') : 'danger',
                        });
                        if (body.updated) setTimeout(function () { location.reload(); }, 1200);
                        else trigger.disabled = false;
                    })
                    .catch(function () {
                        Kohl.toast({title: labels.failed, tone: 'danger'});
                        trigger.disabled = false;
                    });
            }
        })();
    </script>
@endpush
