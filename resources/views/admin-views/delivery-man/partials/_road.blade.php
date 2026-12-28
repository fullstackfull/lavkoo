{{-- The road tonight: every rider who has orders on them now, on a scooter whose box is as high as what they carry. The four figures over it are the filters of the list.
     Expects `stands` and `onTheirWay` of RidersOnTheRoad, and `kept`: what the list is already narrowed to. --}}
@php
    use App\Services\Delivery\RidersOnTheRoad;
    use App\Services\Staff\StaffCountryScope;

    $names = [
        RidersOnTheRoad::ROAD => translate('on_the_road_now'),
        RidersOnTheRoad::FREE => translate('ready_for_an_order'),
        RidersOnTheRoad::RESTING => translate('off_their_shift'),
        RidersOnTheRoad::STOPPED => translate('stopped_from_working'),
    ];
    $asked = requestString('stands');
    $comma = session('direction') === 'rtl' ? '، ' : ', ';
    $seesOnlySome = app(StaffCountryScope::class)->restricts();
    $most = max(1, (int) $onTheirWay->max('underway_count'));
@endphp
<svg class="k-tonight__moulds" width="0" height="0" aria-hidden="true" focusable="false">
    <symbol id="k-scooter" viewBox="0 0 92 70">
        <path class="is-beam" d="M79 34l13-7v22l-13-9z"/>
        <path class="is-body" d="M6 47c0-7.500 6-12 14-12h16c4 0 5.500 3 6.500 7l1.500 7h15L66 30.500c.6-2.500-.4-4-2.600-4.500l1-3.500c5 .8 8 4 9 9l4 21-6 1-1.500-7.500c-5 2-8.500 5.500-9.700 11H34c-1-6-6-10-12.500-10-5.500 0-10 2.700-12.300 7L4 54z"/>
        <path class="is-seat" d="M18 34.500c0-2.600 1.600-4 4.500-4H39c2.600 0 3.800 1.600 3.300 4z"/>
        <circle class="is-wheel" cx="21" cy="58" r="8.500"/><circle class="is-wheel" cx="72" cy="58" r="8.500"/>
        <path class="is-rider" d="M31 31c-2-9 1-17 8-18.500 6-1.200 9.500 2 11.500 6.500l4 4.500 8-.8.700 4-10 2.300-6-3.800-1 6 7 5-2 12h-5.500l1-9-9-4.500c-4-1-6-1.500-6.700-3.700z"/>
        <path class="is-helmet" d="M36.500 9.500C36 4 39.700.8 44.500.8c5 0 8 3.600 8 8.200l1.300 1.400-1.500 1.600-5.600.3-1.200 2.700c-5 .2-8.500-1.600-9-5.500z"/>
    </symbol>
</svg>
<section class="k-night k-stage k-tonight" aria-label="{{ translate('where_the_riders_stand') }}">
    <nav class="k-tonight__stands">
        @foreach ($names as $stand => $name)
            <a class="is-{{ $stand }}" @if ($asked === $stand) aria-current="true" @endif
               href="{{ route('admin.delivery-man.list', $asked === $stand ? $kept : ['stands' => $stand] + $kept) }}">
                <b class="k-num">{{ number_format($stands[$stand]) }}</b><span>{{ $name }}</span>
            </a>
        @endforeach
    </nav>
    <div class="k-tonight__street">
        <svg class="k-tonight__town" viewBox="0 0 1040 120" preserveAspectRatio="xMaxYMax slice" aria-hidden="true" focusable="false">
            <g class="is-far"><path d="M250 120V84h44V66h30v54zM388 120V72c0-13 26-13 26 0v48zM470 120V88h60v32zM566 120V60h36v60zM640 120V80h54v40zM728 120V64c0-22 44-22 44 0v56zM816 120V76h40v44z"/></g>
            <g class="is-near"><path d="M330 120V92h52v28zM520 120V82h34V72h22v48zM680 120V90c0-15 34-15 34 0v30zM868 120V58h46v62zM926 120V78c0-26 52-26 52 0v42zM988 120V68h52v52z"/></g>
            <g class="is-lit"><path d="M342 100h6v9h-6zM360 100h6v9h-6zM530 90h5v8h-5zM542 90h5v8h-5zM558 80h6v9h-6zM692 96h9v12h-9zM878 68h7v10h-7zM896 68h7v10h-7zM878 88h7v10h-7zM946 84h12v16h-12zM998 78h8v11h-8zM1016 78h8v11h-8zM1016 98h8v11h-8z"/></g>
        </svg>
        <span class="k-tonight__shop" aria-hidden="true"><svg viewBox="0 0 92 104"><path class="is-wall" d="M8 104V34h76v70z"/><path class="is-awning" d="M4 20h84l4 18c0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0 0 7-9.200 7-9.200 0z"/><path class="is-door" d="M46 104V72c0-19 28-19 28 0v32z"/><path class="is-window" d="M16 58h22v24H16z"/></svg></span>
        @if ($onTheirWay->isEmpty())
            <p class="k-tonight__quiet">{{ translate('nobody_is_on_the_road_with_an_order_now') }}</p>
        @else
            <ol class="k-tonight__lanes">
                @foreach ($onTheirWay as $rider)
                    @php $name = trim($rider['f_name'] . ' ' . $rider['l_name']); @endphp
                    <li><a href="{{ $seesOnlySome ? route('admin.delivery-man.order-history-log', ['id' => $rider['id']]) : route('admin.delivery-man.earning-statement-overview', ['id' => $rider['id']]) }}" style="--k-load:{{ round($rider->underway_count / $most, 2) }}"
                           data-k-tip="{{ $name . $comma . translate('orders_with_them_now') }}: {{ $rider->underway_count }}" aria-label="{{ $name . $comma . translate('orders_with_them_now') }}: {{ $rider->underway_count }}">
                        <b><span class="k-num">{{ $rider->underway_count }}</span></b><svg viewBox="0 0 92 70" aria-hidden="true"><use href="#k-scooter"/></svg>
                    </a></li>
                @endforeach
            </ol>
        @endif
    </div>
    <p class="k-tonight__key">
        <span>{{ translate('the_higher_the_box_the_more_orders_the_rider_has_on_them') }}</span>
        @if ($stands[RidersOnTheRoad::ROAD] > $onTheirWay->count())<span>{{ translate('further_riders_on_the_road') }}: <span class="k-num">{{ $stands[RidersOnTheRoad::ROAD] - $onTheirWay->count() }}</span></span>@endif
        @if ($seesOnlySome)<span>{{ translate('counted_from_the_orders_of_your_countries') }}</span>@endif
    </p>
</section>
