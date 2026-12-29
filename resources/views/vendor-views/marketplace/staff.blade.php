@extends('layouts.vendor.app')

@section('title', translate('staff_and_roles'))

@section('content')
    @php
        use App\Services\Marketplace\DoorsOfTheShop;

        $holdersOf = $staff->countBy('seller_role_id');
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('staff_and_roles')" :subtitle="translate('who_opens_which_door_of_your_shop')">
            @if ($isOpenToMe)
            <x-slot:actions>
                <x-k.button data-toggle="offcanvas" data-target=".k-new-role">{{ translate('create_role') }}</x-k.button>
                <x-k.button variant="primary" icon="plus" data-toggle="offcanvas" data-target=".k-new-person">{{ translate('add_staff_member') }}</x-k.button>
            </x-slot:actions>
            @endif
        </x-k.page-header>
        @includeUnless($isOpenToMe, 'vendor-views.partials._for-the-whole-shop')

        <section aria-labelledby="k-crew-name">
            <h2 id="k-crew-name" class="k-crew-head">{{ translate('team') }} <span class="k-num">{{ $staff->count() }}</span></h2>
            @if ($staff->isEmpty())
                <x-k.empty scene="door" :title="translate('no_staff_yet')" :text="translate('you_open_every_door_yourself_give_somebody_a_role_and_they_help_you')" />
            @else
                <ul class="k-crew">
                    @foreach ($staff as $s)
                        <li class="{{ $s->status === 'active' ? '' : 'is-off' }}">
                            <span class="k-crew__face" aria-hidden="true">{{ mb_substr($s->name, 0, 1) }}</span>
                            <h3 dir="auto">{{ $s->name }}</h3>
                            <p class="k-crew__role" dir="auto">{{ $s->role?->name ?: translate('no_role') }}</p>
                            <p class="k-crew__reach"><bdi>{{ $s->email }}</bdi></p>
                            @include('vendor-views.marketplace.partials._doors', ['held' => $s->role?->permissions ?? []])
                            <footer>
                                <span class="k-crew__state">{{ $s->status === 'active' ? translate('may_come_in') : translate('stays_outside_for_now') }}</span>
                                @if ($isOpenToMe)<form action="{{ route('vendor.business-settings.staff.destroy', $s->id) }}" method="post" id="staff-goes-{{ $s->id }}">
                                    @csrf @method('DELETE')
                                    <button type="button" class="k-round show-delete-data-alert" data-id="staff-goes-{{ $s->id }}" data-alert-title="{{ translate('take_this_person_off_the_team') }}" data-alert-text="{{ $s->name }}" data-k-tip="{{ translate('remove') }}" aria-label="{{ translate('remove') }}: {{ $s->name }}"><x-k.icon name="trash" :size="17" /></button>
                                </form>@endif
                            </footer>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="k-crewdoor">
            <x-k.scene name="door_open" :height="112" />
            <div>
                <h2>{{ translate('staff_sign_in_link') }}</h2>
                <p>{{ translate('share_this_link_with_your_staff_to_sign_in') }}.</p>
            </div>
            <div class="k-crewdoor__address">
                <input type="text" readonly class="form-control" dir="ltr" value="{{ route('vendor.staff-auth.login') }}" aria-label="{{ translate('staff_sign_in_link') }}">
                <button type="button" class="k-round" data-k-copies="{{ route('vendor.staff-auth.login') }}" data-k-copied="{{ translate('Copied') }}" aria-label="{{ translate('copy') }}" data-k-tip="{{ translate('copy') }}"><x-k.icon name="copy" :size="17" /></button>
                <a href="{{ route('vendor.staff-auth.login') }}" target="_blank" rel="noopener" class="k-round" aria-label="{{ translate('open') }}" data-k-tip="{{ translate('open') }}"><x-k.icon name="external" :size="17" /></a>
            </div>
        </section>

        <section aria-labelledby="k-roles-name">
            <h2 id="k-roles-name" class="k-crew-head">{{ translate('roles') }} <span class="k-num">{{ $roles->count() }}</span></h2>
            @if ($roles->isEmpty())
                <x-k.empty scene="door" :title="translate('no_roles_yet')" :text="translate('a_role_is_a_bunch_of_keys_choose_which_doors_it_opens')" />
            @else
                <ul class="k-shoproles">
                    @foreach ($roles as $r)
                        <li class="{{ $r->status === 'active' ? '' : 'is-off' }}">
                            <div>
                                <h3 dir="auto">{{ $r->name }}</h3>
                                <p>{{ translate('people') }}: <span class="k-num">{{ $holdersOf[$r->id] ?? 0 }}</span>@if($r->status !== 'active') <b>{{ translate('rests') }}</b>@endif</p>
                            </div>
                            @include('vendor-views.marketplace.partials._doors', ['held' => $r->permissions ?? []])
                            <p class="k-shoproles__may">{{ collect($r->permissions ?? [])->map(fn (string $key): string => DoorsOfTheShop::right(key: $key))->implode(translate('list_comma') . ' ') ?: translate('opens_nothing_yet') }}</p>
                            @if ($isOpenToMe)<form action="{{ route('vendor.business-settings.staff.roles.destroy', $r->id) }}" method="post" id="role-goes-{{ $r->id }}">
                                @csrf @method('DELETE')
                                <button type="button" class="k-round show-delete-data-alert" data-id="role-goes-{{ $r->id }}" data-alert-title="{{ translate('delete_this_role') }}" data-alert-text="{{ $r->name }}" data-k-tip="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $r->name }}"><x-k.icon name="trash" :size="17" /></button>
                            </form>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @if ($isOpenToMe)
    <div class="k-new-person offcanvas-sidebar k-asks" role="dialog" aria-modal="true" aria-labelledby="k-new-person-name">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content">
            <header class="offcanvas-header">
                <h2 id="k-new-person-name">{{ translate('add_staff_member') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <form action="{{ route('vendor.business-settings.staff.store') }}" method="post" class="k-rest">
                @csrf
                <div class="offcanvas-body">
                    <x-k.field :label="translate('name')" for="staff-name" required>
                        <input type="text" name="name" id="staff-name" class="form-control" value="{{ old('name') }}" required maxlength="120" dir="auto" autocomplete="off">
                    </x-k.field>
                    <x-k.field :label="translate('email')" for="staff-email" :hint="translate('they_sign_in_with_it')" required>
                        <input type="email" name="email" id="staff-email" class="form-control" value="{{ old('email') }}" required maxlength="191" dir="ltr" autocomplete="off">
                    </x-k.field>
                    <x-k.field :label="translate('first_password')" for="staff-password" :hint="translate('tell_it_to_them_yourself')" required>
                        <input type="password" name="password" id="staff-password" class="form-control" required minlength="6" dir="ltr" autocomplete="new-password">
                    </x-k.field>
                    <x-k.field :label="translate('role')" for="staff-role">
                        <select name="seller_role_id" id="staff-role" class="form-control">
                            <option value="">{{ translate('no_role') }}</option>
                            @foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                        </select>
                    </x-k.field>
                </div>
                <footer class="offcanvas-footer k-asks__foot">
                    <button type="button" class="k-btn k-btn--ghost" data-dismiss="offcanvas">{{ translate('cancel') }}</button>
                    <button class="k-btn k-btn--primary">{{ translate('add') }}</button>
                </footer>
            </form>
        </div>
    </div>

    <div class="k-new-role offcanvas-sidebar k-asks" role="dialog" aria-modal="true" aria-labelledby="k-new-role-name">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content">
            <header class="offcanvas-header">
                <h2 id="k-new-role-name">{{ translate('create_role') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <form action="{{ route('vendor.business-settings.staff.roles.store') }}" method="post" class="k-rest">
                @csrf
                <div class="offcanvas-body">
                    <x-k.field :label="translate('role_name')" for="role-name" :hint="translate('for_example_who_packs_the_orders')" required>
                        <input type="text" name="name" id="role-name" class="form-control" required maxlength="120" dir="auto" autocomplete="off">
                    </x-k.field>
                    <h3 class="k-roledoors-head">{{ translate('which_doors_does_it_open') }}</h3>
                    <ul class="k-roledoors">
                        @foreach ($catalog as $group => $perms)
                            <li>
                                <span class="k-archway" aria-hidden="true"><x-k.icon :name="DoorsOfTheShop::door(group: $group)['icon']" :size="20" /></span>
                                <fieldset>
                                    <legend>{{ DoorsOfTheShop::door(group: $group)['name'] }}</legend>
                                    @foreach ($perms as $perm)
                                        <label><input type="checkbox" class="k-tick" name="permissions[]" value="{{ $perm }}"> {{ DoorsOfTheShop::right(key: $perm) }}</label>
                                    @endforeach
                                </fieldset>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <footer class="offcanvas-footer k-asks__foot">
                    <button type="button" class="k-btn k-btn--ghost" data-dismiss="offcanvas">{{ translate('cancel') }}</button>
                    <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
                </footer>
            </form>
        </div>
    </div>
    @endif
@endsection
