@extends('layouts.admin.app')

@section('title', translate('product_Bulk_Import'))

@section('content')
    <x-k.area name="shelf" script />
    @php
        use App\Services\Catalog\ProductSheet;
        use App\Services\Catalogue\ProductFacts;
        use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

        $columns = ProductSheet::COLUMNS + app(ProductFacts::class)->columns();

        $refusal = session('sheetRefusal');
        $faults = collect($refusal['faults'] ?? []);
        $faultyColumns = $faults->pluck('column')->unique()->all();
    @endphp
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Bulk_Import')" :subtitle="translate('many_products_in_one_sheet')" />

        @if ($refusal)
            <section class="k-wrong" aria-labelledby="what-was-wrong">
                <header>
                    <x-k.icon name="alert" :size="26" />
                    <div>
                        <h2 id="what-was-wrong">{{ translate('nothing_was_imported') }}</h2>
                        @if ($faults->isEmpty())<p>{{ $refusal['said'] }}</p>@endif
                    </div>
                </header>
                @if ($faults->isNotEmpty())
                    <ol>
                        @foreach ($faults->groupBy('line') as $line => $cells)
                            <li>
                                <span class="k-wrong__line"><small>{{ translate('line_of_the_sheet') }}</small> <b class="k-num">{{ $line }}</b></span>
                                <span class="k-wrong__cells">
                                    @if ($cells->first()['product'] !== '')<b dir="auto">{{ $cells->first()['product'] }}</b>@endif
                                    @foreach ($cells as $cell)
                                        <code dir="ltr">{{ $cell['column'] }}</code>
                                    @endforeach
                                </span>
                                <small>{{ $cells->first()['isKnown'] ? translate('is_empty_and_has_to_be_filled') : translate('the_columns_are_not_those_of_the_sheet') }}</small>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endif

        <ol class="k-way3">
            <li>
                <h2>{{ translate('take_the_sheet') }}</h2>
                <div class="k-way3__takes">
                    <a href="{{dynamicAsset(path: 'public/assets/product_bulk_format.xlsx')}}" download="" class="k-take">
                        <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                        <span><b>{{translate('With_Existing_Data')}}</b> <small>{{ translate('two_products_show_how_a_line_is_written') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                    <a href="{{dynamicAsset(path: 'public/assets/product_bulk_format_without_data.xlsx')}}" download="" class="k-take">
                        <span class="k-take__sheet" aria-hidden="true"></span>
                        <span><b>{{translate('Without_Any_Data')}}</b> <small>{{ translate('only_the_names_of_the_columns') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                    <a href="{{ route('admin.products.sheet.export') }}" class="k-take">
                        <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                        <span><b>{{ translate('the_products_i_have') }}</b> <small>{{ translate('change_them_in_the_sheet_and_bring_it_back') }}</small></span>
                        <x-k.icon name="download" :size="19" />
                    </a>
                </div>
            </li>

            <li>
                <h2>{{ translate('fill_it') }}</h2>
                <p>{{ translate('one_line_for_each_product_the_columns_keep_their_names') }}</p>
                <div class="k-grid" dir="ltr" tabindex="0" role="region" aria-label="{{ translate('the_columns_of_the_sheet') }}">
                    <table>
                        <thead>
                            <tr aria-hidden="true"><td></td>@foreach ($columns as $example)<td>{{ Coordinate::stringFromColumnIndex($loop->iteration) }}</td>@endforeach</tr>
                            <tr>
                                <td aria-hidden="true">1</td>
                                @foreach ($columns as $column => $example)
                                    <th scope="col" @class(['is-needed' => ProductSheet::hasToBeFilled(column: $column), 'is-wrong' => in_array($column, $faultyColumns, true)])>{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td aria-hidden="true">2</td>
                                @foreach ($columns as $example)<td>{{ $example }}</td>@endforeach
                            </tr>
                            <tr aria-hidden="true"><td>3</td>@foreach ($columns as $example)<td></td>@endforeach</tr>
                        </tbody>
                    </table>
                </div>
                <p class="k-grid__key"><i></i> {{ translate('has_to_be_filled_in_every_line') }}</p>
            </li>

            <li>
                <h2>{{ translate('bring_it_back') }}</h2>
                <form class="product-form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate k-bring" action="{{route('admin.products.bulk-import')}}" method="POST"
                      enctype="multipart/form-data" novalidate="novalidate">
                    @csrf
                    @include('admin-views.product.partials._what-a-sheet-does')
                    @include('admin-views.product.partials._bulk-import-country')
                    <div class="form-group">
                        <label class="k-bring__place input_image" for="inputFile" data-title="{{translate('drag_&_drop_file_or_browse_file')}}">
                            <span class="k-take__sheet is-filled" aria-hidden="true"></span>
                            <input type="file" data-picture="products_sheet"
                                   name="products_file"
                                   accept=".xlsx, .xls"
                                   class="action-upload-section-dot-area"
                                   data-max-size="{{ getFileUploadMaxSize(type: 'file') }}"
                                   data-required-msg="{{ translate('file_field_is_required') }}"
                                   id="inputFile"
                                   required>
                        </label>
                        <x-media-guide for="products_sheet" />
                    </div>
                    <div class="k-bring__do">
                        <button type="submit" class="k-btn k-btn--primary">{{translate('Import_items_file')}}</button>
                        <button type="reset" class="k-btn k-btn--ghost action-onclick-reload-page">{{translate('reset')}}</button>
                    </div>
                </form>
            </li>
        </ol>
    </div>
@endsection
