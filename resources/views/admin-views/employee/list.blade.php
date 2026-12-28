@extends('layouts.admin.app')

@section('title', translate('employee_list'))

@section('content')
    @php
        use App\Services\Staff\StaffByMarket;

        $search = requestString('searchValue');
        $role = requestString('admin_role_id') ?: 'all';
        $market = requestString('market');
        $asked = static fn (array $change): string => route('admin.employee.list', array_filter([...['searchValue' => $search, 'admin_role_id' => $role === 'all' ? null : $role, 'market' => $market], ...$change]));
        $most = max([1, $everywhere, ...array_column($markets, 'people')]);
        $aPane = (int) ceil($most / 30);
        $isNarrowed = $search !== '' || $role !== 'all' || $market !== '';
        $storeys = $markets === [] ? [] : [StaffByMarket::EVERYWHERE => ['name' => translate('every_market'), 'people' => $everywhere], ...$markets];
    @endphp
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('who_works_with_us_and_where')" :subtitle="translate('employees') . ': ' . $people->sum()">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download" :href="route('admin.employee.export', array_filter(['role' => request('admin_role_id'), 'searchValue' => request('searchValue'), 'market' => $market]))">{{ translate('export') }}</x-k.button>
                <x-k.button variant="primary" icon="plus" :href="route('admin.employee.add-new')">{{ translate('take_on_somebody_new') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($storeys)
            <nav class="k-pane k-night k-office" style="--k-storeys: {{ min(count($storeys), 11) }}" aria-label="{{ translate('people_by_market') }}">
                @foreach ($storeys as $code => $storey)
                    <a href="{{ $asked(['market' => $market === $code ? null : $code]) }}" @if ($market === $code) aria-current="true" @endif>
                        <span class="k-office__windows" aria-hidden="true">@for ($pane = 0; $pane < 30; $pane++)<i @class(['is-lit' => $pane * $aPane < $storey['people']])></i>@endfor</span>
                        <b class="k-num">{{ $storey['people'] }}</b>
                        <span class="k-office__name">@if ($code === StaffByMarket::EVERYWHERE)<x-k.icon name="globe" :size="18" />@else<x-k.flag :market="$code" :size="18" />@endif{{ $storey['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="k-staff__ask">
            <form action="{{ url()->current() }}" method="GET" class="k-search" role="search">
                @if ($role !== 'all')<input type="hidden" name="admin_role_id" value="{{ $role }}">@endif
                @if ($market !== '')<input type="hidden" name="market" value="{{ $market }}">@endif
                <x-k.icon name="search" :size="15" />
                <input type="search" name="searchValue" class="k-input" placeholder="{{ translate('search_by_name_or_email_or_phone') }}" aria-label="{{ translate('search_by_name_or_email_or_phone') }}" value="{{ $search }}">
            </form>
            <nav class="k-staff__roles" aria-label="{{ translate('role') }}">
                <a href="{{ $asked(['admin_role_id' => null]) }}" @if ($role === 'all') aria-current="true" @endif>{{ translate('every_role') }}</a>
                @foreach ($employee_roles as $employee_role)
                    @if (($people[$employee_role['id']] ?? 0) || $role == $employee_role['id'])
                        <a dir="auto" href="{{ $asked(['admin_role_id' => $employee_role['id']]) }}" @if ($role == $employee_role['id']) aria-current="true" @endif>{{ $employee_role['name'] }}@if ($search === '' && $market === '') <span class="k-num">{{ $people[$employee_role['id']] ?? 0 }}</span>@endif</a>
                    @endif
                @endforeach
            </nav>
        </div>

        @if ($employees->total() > 0)
            <ul class="k-nameplates">
                @foreach ($employees as $employee)
                    @include('admin-views.employee.partials._plate', ['markets' => $marketsOf[$employee['id']]])
                @endforeach
            </ul>
            <div class="k-pager">
                <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $employees->firstItem() }}–{{ $employees->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $employees->total() }}</span></span>
                <div>{!! $employees->appends(request()->except('page'))->links() !!}</div>
            </div>
        @elseif ($isNarrowed)
            <x-k.empty icon="customers" :title="translate('nobody_like_this_works_here')">
                <x-slot:action><x-k.button :href="route('admin.employee.list')">{{ translate('show_everybody') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            <x-k.empty icon="customers" :title="translate('you_work_here_alone')" :text="translate('take_somebody_on_and_choose_what_they_may_open')">
                <x-slot:action><x-k.button variant="primary" icon="plus" :href="route('admin.employee.add-new')">{{ translate('take_on_somebody_new') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif
    </div>
@endsection
