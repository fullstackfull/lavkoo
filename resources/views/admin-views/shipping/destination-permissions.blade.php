@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@extends('layouts.admin.app')

@section('title', translate('shipping_permissions'))

@section('content')
@if (!StorefrontResolver::fromConfig()->isEnabled())
    <x-k.area name="delivery" />
    @include('admin-views.shipping._between-countries-is-off', ['title' => translate('shipping_permissions')])
@else
    @php
        $nameOf = fn (string $country): string => StorefrontChoice::nameOf(country: $country);
        $granted = $permissions->keyBy('destination_country');
        $firstFree = collect($countries)->first(fn (string $country): bool => !$granted->has($country)) ?? ($countries[0] ?? null);
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('shipping_permissions')" :subtitle="translate('shipping_permissions_subtitle')"
                         :back="request()->filled('product_id') ? route('admin.shipping.destination-permissions.index') : null">
            <x-slot:actions>
                {{-- A product is found by its name or its number; what is asked for is its number, and finding it grants nothing. --}}
                <form action="{{ route('admin.shipping.destination-permissions.index') }}" method="GET" class="k-passport__which" role="search" data-k-finds-product="{{ route('admin.products.picker-options') }}" data-k-none="{{ translate('no_product_has_this_name') }}">
                    <input type="hidden" name="product_id" value="{{ requestString('product_id') }}">
                    <div class="k-search">
                        <x-k.icon name="search" :size="16" />
                        <input type="search" class="k-input" id="product_id" autocomplete="off" aria-label="{{ translate('name_or_number_of_the_product') }}" placeholder="{{ translate('name_or_number_of_the_product') }}">
                    </div>
                    <x-k.button type="submit" variant="primary">{{ translate('open_its_passport') }}</x-k.button>
                    <div class="k-passport__found" aria-live="polite" hidden></div>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.partials._session-answer')

        @if ($errors->any())
            <x-k.word tone="danger">{{ $errors->first() }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.word tone="warning">{{ translate('the_shipping_permission_table_has_not_been_created_yet') }}</x-k.word>
        @endif

        @if ($product)
            {{-- The passport of the product: its picture on the first page, and a stamp of every country that lets it in. --}}
            <div class="k-passport" data-k-passport>
                <section class="k-passport__book">
                    <div class="k-passport__who">
                        <p>{{ translate('passport_of_a_product') }}</p>
                        <img src="{{ getStorageImages(path: storageLink('product/thumbnail', $product->thumbnail ?? null, $product->thumbnail_storage_type ?? 'public'), type: 'backend-product') }}" alt="" width="200" height="200">
                        <h2 dir="auto">{{ $product->name }}</h2>
                        <p class="k-num">{{ $product->id }}</p>
                    </div>
                    <div class="k-passport__stamps">
                        <h3>{{ translate('countries_that_let_it_in') }}: <span class="k-num">{{ $granted->filter(fn ($permission): bool => $permission->may_ship && $permission->may_export && $permission->may_import)->count() }}</span></h3>
                        <ul>
                            @foreach ($countries as $country)
                                @php
                                    $permission = $granted->get($country);
                                    $whole = $permission && $permission->may_ship && $permission->may_export && $permission->may_import;
                                @endphp
                                <li @class(['k-stamp', 'is-whole' => $whole, 'is-part' => $permission && !$whole])>
                                    <button type="button" data-k-stamp="{{ $country }}" data-k-may="{{ json_encode($permission ? $permission->only(['may_ship', 'may_export', 'may_import', 'clearance_reference']) : []) }}">
                                        <x-k.flag :market="$country" :size="34" />
                                        <b>{{ $nameOf($country) }}</b>
                                        <span>{{ $whole ? translate('allowed_in') : ($permission ? translate('not_complete_yet') : translate('not_allowed')) }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                        <p class="k-passport__rule">{{ translate('a_destination_with_no_row_is_refused') }}</p>
                    </div>
                </section>

                <form action="{{ route('admin.shipping.destination-permissions.record') }}" method="POST" class="k-pane k-sheet k-passport__desk">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <h2>{{ translate('stamp_it_for_a_country') }}</h2>
                    <x-k.field :label="translate('destination')" for="destination_country">
                        <select class="form-select" id="destination_country" name="destination_country" required>
                            @foreach ($countries as $country)
                                <option value="{{ $country }}" @selected($country === $firstFree)>{{ $nameOf($country) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    @foreach (['may_ship', 'may_export', 'may_import'] as $permission)
                        <x-k.line :label="translate($permission)" :for="$permission" kind="switch" :hint="translate($permission . '_means')">
                            <label class="switcher" for="{{ $permission }}"><input class="switcher_input" type="checkbox" value="1" id="{{ $permission }}" name="{{ $permission }}"><span class="switcher_control"></span></label>
                        </x-k.line>
                    @endforeach
                    <x-k.field :label="translate('clearance_reference')" for="clearance_reference" :hint="$mayRecordClearance ? translate('the_licence_registration_or_decision_this_permission_rests_on') : translate('you_are_not_authorised_to_record_a_regulatory_clearance')">
                        <input type="text" class="form-control" id="clearance_reference" name="clearance_reference" maxlength="191" dir="auto"
                               @disabled(!$mayRecordClearance)>
                    </x-k.field>
                    @if (!empty($clearanceNeededFor))
                        {{-- Named here so the reference is asked for while the permission is being granted, not discovered by a refused customer. --}}
                        <x-k.word tone="warning">{{ translate('a_clearance_is_required_for') }}: {{ implode(translate('list_comma') . ' ', array_map($nameOf, $clearanceNeededFor)) }}</x-k.word>
                    @endif
                    <x-k.button type="submit" variant="primary">{{ translate('record_the_permission') }}</x-k.button>
                </form>
            </div>

            <h2 class="k-passport__log">{{ translate('what_was_recorded') }}</h2>
            @forelse ($permissions as $permission)
                <div class="k-passport__entry">
                    <x-k.flag :market="$permission->destination_country" :size="28" />
                    <b>{{ $nameOf($permission->destination_country) }}</b>
                    <span class="k-passport__may">
                        @foreach (['may_ship', 'may_export', 'may_import'] as $may)
                            <span @class(['is-not' => !$permission->{$may}])><x-k.icon :name="$permission->{$may} ? 'check' : 'close'" :size="14" /> {{ translate($may) }}</span>
                        @endforeach
                    </span>
                    <span>@if ($permission->clearance_reference){{ translate('clearance_reference') }}: <bdi>{{ $permission->clearance_reference }}</bdi>@endif</span>
                    <span>{{ $permission->recorded_at ? \Illuminate\Support\Carbon::parse($permission->recorded_at)->translatedFormat('j F Y') : '' }}</span>
                    <form action="{{ route('admin.shipping.destination-permissions.record') }}" method="POST">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="destination_country" value="{{ $permission->destination_country }}">
                        <input type="hidden" name="withdraw" value="1">
                        <x-k.button type="submit" size="sm">{{ translate('withdraw') }}</x-k.button>
                    </form>
                </div>
            @empty
                <p class="k-passport__none">{{ translate('this_product_may_not_be_shipped_to_any_other_country') }}</p>
            @endforelse
        @elseif ($opened?->isNotEmpty())
            {{-- The passports that carry something already, closed on the shelf: which countries let the product in, and where a permission is missing. --}}
            <h2 class="k-passport__log">{{ translate('products_that_carry_permissions') }}: <span class="k-num">{{ $opened->total() }}</span></h2>
            <ul class="k-passports">
                @foreach ($opened as $one)
                    @php([$whole, $part] = $one->permissions->partition(fn ($permission): bool => $permission->may_ship && $permission->may_export && $permission->may_import))
                    <li>
                        <a class="k-passports__cover" href="{{ route('admin.shipping.destination-permissions.index', ['product_id' => $one->id]) }}">
                            <span>{{ translate('passport_of_a_product') }}</span>
                            <img src="{{ getStorageImages(path: storageLink('product/thumbnail', $one->thumbnail, $one->thumbnail_storage_type ?? 'public'), type: 'backend-product') }}" alt="" width="104" height="104" loading="lazy">
                            <b dir="auto">{{ $one->name }}</b>
                            <small class="k-num">{{ $one->id }}</small>
                        </a>
                        <dl>
                            @foreach (['allowed_in' => $whole, 'not_complete_yet' => $part] as $said => $those)
                                @if ($those->isNotEmpty())
                                    <div @class(['is-part' => $said === 'not_complete_yet'])>
                                        <dt>{{ translate($said) }}</dt>
                                        <dd>@foreach ($those as $permission)<span><x-k.flag :market="$permission->destination_country" :size="20" /> {{ $nameOf($permission->destination_country) }}</span>@endforeach</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </li>
                @endforeach
            </ul>
            <div class="k-pager">{!! $opened->links() !!}</div>
        @else
            <x-k.empty :scene="request()->filled('product_id') ? 'search_none' : 'parcel'" :title="request()->filled('product_id') ? translate('no_product_has_this_number') : translate('which_product_travels')" :text="translate('find_it_by_its_name_or_its_number_above')">
                @if (App\Utils\Helpers::module_permission_check('catalog'))
                    <x-slot:action><x-k.button :href="route('admin.products.list', ['in-house'])" icon="bottle">{{ translate('open_the_products') }}</x-k.button></x-slot:action>
                @endif
            </x-k.empty>
        @endif
    </div>
@endif
@endsection
