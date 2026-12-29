{{-- The stage of the page: what was sold, in four figures and one skyline that feeds them. The figures arrive with dashboard.js. --}}
<section class="k-pane k-night k-stage k-desk__stage" id="k-sales" data-k-from="sales" aria-labelledby="k-sales-title" @if ($mayReadReports) data-k-cut="top-end" @endif>
    @if ($mayReadReports)
        <a class="k-round k-round--lamp k-round--large k-cut__button" href="{{ route('admin.report.order') }}" aria-label="{{ translate('order_Report') }}"><x-k.icon name="arrow-out" :size="20" :directional="true" /></a>
    @endif
    <div class="k-desk__bar">
        <div class="k-segments k-desk__currencies" data-k-segments data-k-currencies="sales" role="group" aria-label="{{ translate('currency') }}" hidden></div>
    </div>
    <div class="k-figs">
        <div class="k-fig k-fig--lead">
            <div class="k-fig__name">
                <h2 id="k-sales-title">{{ translate('sales') }}</h2>
                <span class="k-change" data-k-change="sales" data-k-words="{{ translate('compared_with_the_period_before') }}"></span>
                <select class="k-pick k-pick--small" data-k-sellers aria-label="{{ translate('who_sold_it') }}" hidden>
                    <option value="">{{ translate('all') }}</option>
                    <option value="in_house">{{ translate('inhouse') }}</option>
                    <option value="vendors">{{ translate('vendors') }}</option>
                </select>
            </div>
            <b class="k-fig__value" data-k-figure="sales"><span class="k-ghost k-ghost--figure"></span></b>
        </div>
        @foreach (['orders' => translate('orders'), 'average' => translate('average_order'), 'back' => translate('canceled_and_returned')] as $figure => $name)
            <div class="k-fig">
                <h3 class="k-fig__name">{{ $name }}</h3>
                <b class="k-fig__value" data-k-figure="{{ $figure }}"><span class="k-ghost k-ghost--figure"></span></b>
                <div class="k-fig__foot">
                    <span class="k-change" data-k-change="{{ $figure }}" data-k-words="{{ translate('compared_with_the_period_before') }}"></span>
                    <span class="k-fig__spark" data-k-sparkle="{{ $figure }}" aria-hidden="true"></span>
                </div>
            </div>
        @endforeach
    </div>
    <div class="k-desk__legend">
        <ul class="k-legend">
            <li><i class="k-key" aria-hidden="true"></i>{{ translate('sales') }}</li>
            <li data-k-only="all"><i class="k-key k-key--fall" aria-hidden="true"></i>{{ translate('canceled_and_returned') }}</li>
        </ul>
        <label class="k-legend__switch" data-k-only="before" hidden>
            <input type="checkbox" id="k-desk-compare" checked>
            <i class="k-key k-key--level" aria-hidden="true"></i>
            <span class="visually-hidden">{{ translate('compare_with_the_period_before') }}: </span><span data-k-say="before"></span>
        </label>
        <button type="button" class="k-round k-round--small" id="k-desk-table" aria-pressed="false" aria-label="{{ translate('show_as_a_table') }}" data-k-tip="{{ translate('show_as_a_table') }}"><x-k.icon name="table" :size="17" /></button>
    </div>
    <div class="k-desk__sky">
        <div id="k-desk-skyline" role="group" aria-label="{{ translate('sales') }}"><div class="k-ghosts">@foreach ([38, 62, 45, 80, 56, 91, 70, 48, 66, 84, 58, 73, 95, 61, 44, 77, 88, 52] as $height)<i class="k-ghost" style="--k-tall: {{ $height }}%"></i>@endforeach</div></div>
        <div class="k-desk__table" id="k-desk-skyline-table" tabindex="0" hidden></div>
    </div>
</section>
