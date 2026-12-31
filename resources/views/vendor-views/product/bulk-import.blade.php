@extends('layouts.vendor.app')

@section('title', translate('product_Bulk_Import'))

@section('content')
    @php
        use App\Services\Catalog\ProductSheet;
        use App\Services\Catalogue\ProductFacts;

        $columns = ProductSheet::COLUMNS + app(ProductFacts::class)->columns();

        $refusal = session('sheetRefusal');
        $faults = collect($refusal['faults'] ?? []);
        $faultyColumns = $faults->pluck('column')->unique()->all();
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Bulk_Import')" :subtitle="translate('many_products_in_one_sheet')" />

        {{-- The sheet that came back from the door: each line that cannot come in, as it stands in the sheet, with the cells to put right. --}}
        @if ($refusal)
            <section class="k-returned" aria-labelledby="what-was-wrong">
                <h2 id="what-was-wrong"><x-k.icon name="undo" :size="20" /> {{ translate('nothing_was_imported') }}</h2>
                @if ($faults->isEmpty())
                    <p>{{ $refusal['said'] }}</p>
                @else
                    <ol>
                        @foreach ($faults->groupBy('line') as $line => $cells)
                            <li>
                                <b class="k-num" title="{{ translate('line_of_the_sheet') }}"><span class="sr-only">{{ translate('line_of_the_sheet') }}: </span>{{ $line }}</b>
                                <span class="k-returned__name" dir="auto">{{ $cells->first()['product'] ?: '—' }}</span>
                                <span class="k-returned__cells">@foreach ($cells as $cell)<code dir="ltr">{{ $cell['column'] }}</code>@endforeach</span>
                                <small>{{ $cells->first()['isKnown'] ? translate('is_empty_and_has_to_be_filled') : translate('the_columns_are_not_those_of_the_sheet') }}</small>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endif

        <ol class="k-errand">
            <li class="k-errand__take">
                <h2>{{ translate('take_the_sheet') }}</h2>
                <div class="k-errand__sheets">
                    <a href="{{dynamicAsset(path: 'public/assets/product_bulk_format.xlsx')}}" download="" class="k-take">
                        <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                        <span><b>{{ translate('With_Existing_Data') }}</b> <small>{{ translate('two_products_show_how_a_line_is_written') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                    <a href="{{dynamicAsset(path: 'public/assets/product_bulk_format_without_data.xlsx')}}" download="" class="k-take">
                        <span class="k-take__sheet" aria-hidden="true"></span>
                        <span><b>{{ translate('Without_Any_Data') }}</b> <small>{{ translate('only_the_names_of_the_columns') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                    <a href="{{ route('vendor.products.sheet.export') }}" class="k-take">
                        <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                        <span><b>{{ translate('the_products_i_have') }}</b> <small>{{ translate('change_them_in_the_sheet_and_bring_it_back') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                </div>
            </li>

            <li class="k-errand__fill">
                <h2>{{ translate('fill_it') }}</h2>
                <p>{{ translate('one_line_for_each_product_the_columns_keep_their_names') }}</p>
                {{-- One line of the sheet, laid out cell after cell, as it reads from its first column to its last. --}}
                <dl class="k-line" dir="ltr" aria-label="{{ translate('the_columns_of_the_sheet') }}">
                    @foreach ($columns as $column => $example)
                        <div @class(['is-needed' => ProductSheet::hasToBeFilled(column: $column), 'is-wrong' => in_array($column, $faultyColumns, true)])>
                            <dt>{{ $column }}</dt>
                            <dd>{{ $example === '' ? '—' : $example }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="k-line__key"><i aria-hidden="true"></i> {{ translate('has_to_be_filled_in_every_line') }}</p>
            </li>

            <li class="k-errand__bring">
                <h2>{{ translate('bring_it_back') }}</h2>
                <form class="product-form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate"
                      action="{{ route('vendor.products.bulk-import') }}" method="POST"
                      enctype="multipart/form-data" novalidate="novalidate">
                    @csrf
                    @include('admin-views.product.partials._what-a-sheet-does')
                    @include('vendor-views.partials._market-of-a-new-row')
                    <div class="form-group">
                        <label class="k-doorway input_image" for="inputFile" data-title="{{ translate('drag_&_drop_file_or_browse_file') }}">
                            <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                            <input type="file" data-picture="products_sheet" name="products_file" accept=".xlsx, .xls"
                                   class="action-upload-section-dot-area"
                                   data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" id="inputFile"
                                   data-required-msg="{{ translate('Products_file_is_required') }}"
                                   required>
                        </label>
                        <x-media-guide for="products_sheet" />
                    </div>
                    <div class="k-errand__do">
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('Import_items_file') }}</button>
                        <button type="reset" class="k-btn k-btn--ghost action-onclick-reload-page">{{ translate('reset') }}</button>
                    </div>
                </form>
            </li>
        </ol>
    </div>
@endsection
