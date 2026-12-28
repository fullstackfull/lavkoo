@extends('layouts.admin.app')

@section('title', translate('product_Attribute_Setup'))

@section('content')
    @php
        use App\Services\Catalogue\AttributeOptionValues;
        $asksForValues = app(AttributeOptionValues::class)->isEnabled();
        $shown = 12;
        [$written, $bare] = $attributes->getCollection()->partition(fn ($attribute) => $values->has($attribute['id']));
    @endphp
    <x-k.area name="catalogue" script />
    <div class="content container-fluid product-attribute-management">
        <x-k.page-header :title="translate('product_Attribute_Setup')" />

        <form id="attribute-form" action="{{ route('admin.attribute.store') }}" method="post" class="k-pane k-new-trait form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" data-k-asks-first data-k-trait-form>
            @csrf
            <input type="hidden" name="attribute_id" id="attribute-id" value="">
            <h2 data-k-new="{{ translate('a_new_attribute') }}" data-k-changed="{{ translate('change_the_attribute') }}">{{ translate('a_new_attribute') }}</h2>
            <p>{{ translate('what_a_customer_chooses_by_before_buying') }}</p>
            @include('admin-views.attribute.partials._names', ['attribute' => null])
            <div class="k-new-trait__end">
                <button type="submit" id="submit-btn" class="btn btn-primary" data-k-new="{{ translate('add') }}" data-k-changed="{{ translate('save_Changes') }}">{{ translate('add') }}</button>
                <button type="button" id="cancel-edit-btn" class="btn btn-secondary" hidden>{{ translate('cancel') }}</button>
                <button type="reset" id="reset-btn" class="btn btn-secondary">{{ translate('reset') }}</button>
            </div>
        </form>

        <section class="k-pane k-traits">
            <header class="k-traits__head">
                <p>{{ translate('the_attributes') }}: <b class="k-num">{{ number_format($attributes->total()) }}</b></p>
                <form action="{{ url()->current() }}" method="GET" role="search" class="k-search">
                    <x-k.icon name="search" :size="15" />
                    <input type="search" name="searchValue" class="k-input" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_in_the_attributes') }}" aria-label="{{ translate('search_in_the_attributes') }}">
                </form>
            </header>

            @if ($attributes->isNotEmpty())
                @if ($written->isNotEmpty())
                    <ul>
                        @foreach ($written as $attribute)@include('admin-views.attribute.partials._trait') @endforeach
                    </ul>
                @endif
                @if ($bare->isNotEmpty())
                    @if ($written->isNotEmpty())<h2 class="k-traits__bare-name">{{ translate('attributes_without_values_yet') }}: <b class="k-num">{{ $bare->count() }}</b></h2>@endif
                    <ul class="k-traits__bare">
                        @foreach ($bare as $attribute)@include('admin-views.attribute.partials._trait') @endforeach
                    </ul>
                @endif
            @elseif (requestString('searchValue') !== '')
                <x-k.empty scene="search_none" :title="translate('no_attribute_is_called_so')" :text="translate('nothing_is_called') . ' «' . requestString('searchValue') . '»'">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.attribute.view') }}">{{ translate('show_all_attributes') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="bottle_empty" :title="translate('no_attribute_yet')" :text="translate('write_the_first_one_above_such_as_size_or_colour')" />
            @endif
        </section>
        @include('admin-views.category.partials._pages', ['categories' => $attributes])
    </div>

    <x-k.dialog id="k-leaving" :title="translate('delete_the_attribute')">
        <form action="{{ route('admin.attribute.delete') }}" method="post" class="k-leaving" data-k-leaving="1">
            @csrf
            <input type="hidden" name="id" value="">
            <p class="k-leaving__name" dir="auto" data-k-leaves="name"></p>
            <ul class="k-leaving__says">
                <li data-k-if="products">{{ translate('products_that_are_chosen_by_it') }}: <b class="k-num" data-k-leaves="products"></b></li>
                <li data-k-if="products">{{ translate('what_is_already_written_on_a_product_stays_but_the_attribute_can_no_longer_be_chosen') }}</li>
                <li data-k-if="!products">{{ translate('no_product_is_chosen_by_it') }}</li>
                <li class="is-hard">{{ translate('a_deleted_attribute_cannot_be_brought_back') }}</li>
            </ul>
            <footer class="k-leaving__end">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="submit" class="btn btn-danger" data-k-plain="{{ translate('delete_the_attribute') }}">{{ translate('delete_the_attribute') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endsection
