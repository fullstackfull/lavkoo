@php
    use App\Services\Catalog\Sheets\ReadingOfASheet;
    use App\Services\Catalog\Sheets\SheetOfProducts;

    $does = old(SheetOfProducts::DOES, ReadingOfASheet::ADD);
@endphp
{{-- What the sheet that is brought does: a product that is there is found by its code or its barcode, and only the filled cells of its line change it. --}}
<div class="k-sheet-does">
    <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('what_does_the_sheet_do') }}">
        @foreach ([ReadingOfASheet::ADD => 'bring_new_products', ReadingOfASheet::CHANGE => 'change_those_i_have', ReadingOfASheet::BOTH => 'both_of_them'] as $one => $name)
            <label><input class="visually-hidden" type="radio" name="{{ SheetOfProducts::DOES }}" value="{{ $one }}" @checked($does === $one)>{{ translate($name) }}</label>
        @endforeach
    </div>
    <p class="k-note">{{ translate('how_a_sheet_finds_and_changes_products') }}</p>
</div>
