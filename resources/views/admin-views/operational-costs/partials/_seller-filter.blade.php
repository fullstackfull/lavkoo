{{-- Whose books are read. Expects $sellers (list<int>) and $selected (?int, null for every seller). --}}
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\SellerScope')
<label class="k-cost-ask__whose" for="filter-seller"><span>{{ translate('books_of') }}</span>
    <select class="k-pick" id="filter-seller" name="seller">
        @foreach (array_values(array_unique([...$sellers, ...($selected === null ? [] : [$selected])])) as $sellerOption)
            <option value="{{ $sellerOption }}" @selected($selected === $sellerOption)>{{ SellerScope::label($sellerOption) }}</option>
        @endforeach
        <option value="{{ SellerScope::ALL }}" @selected($selected === null)>{{ translate('all_sellers') }}</option>
    </select>
</label>
