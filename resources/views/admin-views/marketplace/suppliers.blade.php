@extends('layouts.admin.app')

@section('title', translate('suppliers'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('suppliers')" :subtitle="translate('who_sends_you_goods_and_what_is_on_its_way_from_them')">
            <x-slot:actions>
                <a href="{{ route('admin.marketplace.purchase-orders.index') }}" class="k-btn k-btn--secondary">{{ translate('purchase_orders') }}</a>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-supplier" aria-controls="new-supplier"><x-k.icon name="plus" :size="16" />{{ translate('add_supplier') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($suppliers->isNotEmpty() || $search)
            <form method="get" class="k-byname" role="search">
                <label class="visually-hidden" for="supplier-search">{{ translate('search') }}</label>
                <input type="search" name="search" id="supplier-search" value="{{ $search }}" class="form-control" placeholder="{{ translate('name_of_a_supplier') }}">
                <button class="k-round" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
            </form>
        @endif

        @if ($suppliers->isEmpty())
            <x-k.empty scene="van" :title="translate($search ? 'no_supplier_has_this_name' : 'no_suppliers_yet')" :text="translate($search ? 'write_fewer_letters_of_it' : 'add_the_first_one_and_order_from_it')" />
        @else
            <ul class="k-senders">
                @foreach ($suppliers as $s)
                    @php
                        $from = $coming[$s->id] ?? null;
                        $photos = collect($from['products'] ?? [])->map(static fn (int $id): ?array => $goods[$id] ?? null)->filter()->take(4);
                    @endphp
                    <li @class(['k-sender', 'is-resting' => $s->status !== 'active'])>
                        <div class="k-sender__plate">
                            <span class="k-sender__sign" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($s->name), 0, 1)) }}</span>
                            <div>
                                <h2><bdi>{{ $s->name }}</bdi></h2>
                                @if ($s->contact_name)<p><bdi>{{ $s->contact_name }}</bdi></p>@endif
                                @if ($s->phone || $s->email)<p class="k-sender__call"><a href="{{ $s->phone ? 'tel:' . $s->phone : 'mailto:' . $s->email }}" dir="ltr">{{ $s->phone ?: $s->email }}</a></p>@endif
                                @if ($s->tax_number)<p class="k-sender__tax">{{ translate('Tax_Number') }}: <span class="k-num">{{ $s->tax_number }}</span></p>@endif
                            </div>
                        </div>
                        <div class="k-sender__road">
                            @if ($from)
                                <div class="k-sender__load" aria-hidden="true">
                                    @foreach ($photos as $one)<img src="{{ $one['picture'] }}" alt="" width="38" height="46" loading="lazy">@endforeach
                                    <x-k.scene name="van_drive" :height="58" />
                                </div>
                                <p><b>{{ translate('pieces_on_their_way') }}: <span class="k-num">{{ number_format($from['pieces']) }}</span></b>
                                    <span>{{ translate('orders') }}: <span class="k-num">{{ $from['orders'] }}</span></span></p>
                                @if ($from['next'])<p @class(['is-late' => $from['late']])>{{ translate($from['late'] ? 'it_was_expected_on' : 'expected_on') }} {{ dateForItsReaders($from['next'], 'j M Y') }}</p>@else<p>{{ translate('without_a_day') }}</p>@endif
                            @elseif ($s->status === 'active')
                                <p class="k-sender__none">{{ translate('nothing_on_its_way') }}</p>
                            @else
                                <p class="k-sender__none">{{ translate('no_new_orders_go_to_it') }}</p>
                            @endif
                        </div>
                        <div class="k-sender__do">
                            <button class="k-round k-round--small" type="button" data-bs-toggle="offcanvas" data-bs-target="#edit-{{ $s->id }}" aria-controls="edit-{{ $s->id }}" aria-label="{{ translate('edit') }}: {{ $s->name }}"><x-k.icon name="edit" :size="17" /></button>
                            <form action="{{ route('admin.marketplace.suppliers.destroy', $s->id) }}" method="post">
                                @csrf @method('DELETE')
                                <button class="k-round k-round--small" data-k-sure="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $s->name }}"><x-k.icon name="trash" :size="17" /></button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
        @endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-supplier" aria-labelledby="new-supplier-title" @if (old('from_drawer') === 'new-supplier' && $errors->any()) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-supplier-title">{{ translate('add_supplier') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.suppliers.store') }}" method="post">
            @csrf
            @include('admin-views.marketplace.partials.supply._supplier-form', ['s' => null, 'drawer' => 'new-supplier'])
            <button class="k-btn k-btn--primary">{{ translate('add_supplier') }}</button>
        </form>
    </div>
    @foreach ($suppliers as $s)
        <div class="offcanvas offcanvas-end" tabindex="-1" id="edit-{{ $s->id }}" aria-labelledby="edit-{{ $s->id }}-title" @if (old('from_drawer') === 'edit-' . $s->id && $errors->any()) data-k-sent-back @endif>
            <div class="offcanvas-header">
                <h2 class="offcanvas-title" id="edit-{{ $s->id }}-title"><bdi>{{ $s->name }}</bdi></h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
            </div>
            <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.suppliers.update', $s->id) }}" method="post">
                @csrf @method('PUT')
                @include('admin-views.marketplace.partials.supply._supplier-form', ['drawer' => 'edit-' . $s->id])
                <x-k.field :label="translate('do_you_order_from_it')" :for="'edit-' . $s->id . '-status'">
                    <x-k.choose :for="'edit-' . $s->id . '-status'" look="words" :label="translate('do_you_order_from_it')">
                        <x-k.choice value="active">{{ translate('yes') }}</x-k.choice>
                        <x-k.choice value="inactive">{{ translate('not_now') }}</x-k.choice>
                    </x-k.choose>
                    <select name="status" id="edit-{{ $s->id }}-status" class="form-control">
                        <option value="active" @selected($s->status === 'active')>{{ translate('active') }}</option>
                        <option value="inactive" @selected($s->status === 'inactive')>{{ translate('inactive') }}</option>
                    </select>
                </x-k.field>
                <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
            </form>
        </div>
    @endforeach
@endsection
