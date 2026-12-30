@extends('layouts.admin.app')

@section('title', translate('what_they_can_do') . ': ' . $employee['name'])

@section('content')
    @php
        use App\Services\AdminService;
        use App\Services\Staff\DoorsOfTheRoles;
        use App\Services\Storefront\StorefrontChoice;

        $doors = DoorsOfTheRoles::doors();
        $isMaster = (int) $employee['admin_role_id'] === AdminService::MASTER_ROLE_ID;
        $reading = $isMaster ? ['open' => array_keys($doors), 'rights' => []] : DoorsOfTheRoles::readingOf(moduleAccess: $employee->role?->status == 1 ? $employee->role->module_access : null);
        $shut = array_diff(array_keys($doors), $reading['open']);
        $rightNames = array_merge(...array_column(DoorsOfTheRoles::behindTheDoors(), 'rights'));
        $paper = ['nid' => translate('NID'), 'passport' => translate('passport')][$employee['identify_type']] ?? $employee['identify_type'];
    @endphp
    <x-k.area name="team" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_they_can_do')" :back="route('admin.employee.list')" :backLabel="translate('employees')">
            <x-slot:actions><x-k.button variant="primary" icon="edit" :href="route('admin.employee.update', [$employee['id']])">{{ translate('edit') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <div @class(['k-person', 'is-off' => !$employee['status']])>
            <aside class="k-pane k-night k-person__card">
                <x-k.avatar :name="$employee['name']" :src="$employee['image'] ? getStorageImages(path: $employee->image_full_url, type: 'backend-profile') : null" />
                <h2 dir="auto">{{ $employee['name'] }}</h2>
                <p dir="auto">{{ isset($employee->role) ? nameForItsReaders($employee->role->name) : translate('role_not_found') }}</p>
                @unless ($employee['status'])<p class="k-person__off">{{ translate('cannot_sign_in_now') }}</p>@endunless
                @include('admin-views.employee.partials._markets', ['named' => true])
                <ul>
                    @if ($employee['phone'])<li><x-k.icon name="phone" :size="15" /><a dir="ltr" href="tel:{{ $employee['phone'] }}">{{ $employee['phone'] }}</a></li>@endif
                    @if ($employee['email'])<li><x-k.icon name="mail" :size="15" /><a dir="ltr" href="mailto:{{ $employee['email'] }}">{{ $employee['email'] }}</a></li>@endif
                    @if (!empty($employee->identify_type))<li><x-k.icon name="card" :size="15" /><span>{{ $paper }} <bdi>{{ $employee['identify_number'] ?? translate('identify_number_not_found') }}</bdi></span></li>@endif
                    <li><x-k.icon name="calendar" :size="15" /><span>{{ translate('works_here_since') }} {{ dateForItsReaders($employee['created_at'], 'j M Y') }}</span></li>
                </ul>
                <small>{{ translate('EMP') }} <bdi>{{ $employee['id'] }}</bdi></small>
            </aside>

            <div class="k-person__reach">
                @if (!$employee['status'] && $reading['open'])<p class="k-person__note">{{ translate('their_sign_in_is_stopped_the_doors_below_wait') }}</p>@endif
                @if ($employee->role && $employee->role->status != 1)<p class="k-person__note">{{ translate('this_role_is_switched_off_so_nothing_opens') }}</p>@endif
                @if ($rolesByMarket)
                    <ul class="k-person__elsewhere">
                        @foreach ($rolesByMarket as $market => $roleName)<li><x-k.flag :market="$market" :size="20" /> <bdi>{{ StorefrontChoice::nameOf(country: $market) }}</bdi> {{ translate('in_this_market_with_the_role') }} <b dir="auto">{{ $roleName }}</b></li>@endforeach
                    </ul>
                @endif
                <section>
                    <h2>{{ $reading['open'] ? translate('these_doors_open') : translate('nothing_opens_for_them_now') }}</h2>
                    <ul class="k-person__doors">
                        @foreach ($reading['open'] as $module)
                            <li><span class="k-archway is-open" aria-hidden="true"><x-k.icon :name="$doors[$module]['icon']" :size="20" /></span><span><b>{{ $doors[$module]['name'] }}</b><small>{{ $doors[$module]['what'] }}</small></span></li>
                        @endforeach
                    </ul>
                </section>
                @if ($reading['rights'])
                    <section>
                        <h2>{{ translate('these_rights_were_given_by_name') }}</h2>
                        <ul class="k-person__rights">@foreach ($reading['rights'] as $right)<li><x-k.icon name="check" :size="16" />{{ $rightNames[$right] }}</li>@endforeach</ul>
                    </section>
                @endif
                @if ($shut)
                    <section class="is-shut">
                        <h2>{{ translate('these_doors_stay_shut') }}</h2>
                        <ul class="k-person__shut">@foreach ($shut as $module)<li><span class="k-archway k-archway--small" aria-hidden="true"><x-k.icon :name="$doors[$module]['icon']" :size="13" /></span>{{ $doors[$module]['name'] }}</li>@endforeach</ul>
                    </section>
                @endif
                @if (isset($employee->role))@unless ($isMaster)<a class="k-person__role" href="{{ route('admin.custom-role.update', [$employee->role->id]) }}">{{ translate('change_what_this_role_opens') }}</a>@endunless @endif
            </div>
        </div>
    </div>
@endsection
