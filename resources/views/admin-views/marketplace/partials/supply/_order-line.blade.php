{{-- One line of an order: a product by its name or a thing in words, how many, and what one costs. $i is its place, $line what stood in it, $one the product it named. --}}
<li class="k-asked">
    <div class="k-asked__what">
        <label for="line-{{ $i }}-product">{{ translate('product') }}</label>
        <div class="k-find" data-k-find="{{ route('admin.marketplace.goods.find') }}" data-k-find-says="{{ translate('write_its_name_or_its_number') }}" data-k-find-none="{{ translate('no_product_has_this_name') }}" @if ($one) data-k-find-known="{{ json_encode($one) }}" @endif>
            <input type="number" name="items[{{ $i }}][product_id]" id="line-{{ $i }}-product" class="form-control" min="1" value="{{ $line['product_id'] ?? '' }}" placeholder="{{ translate('product_id') }}">
        </div>
    </div>
    <div class="k-asked__words"><label for="line-{{ $i }}-words">{{ translate('or_in_words') }}</label><input type="text" name="items[{{ $i }}][description]" id="line-{{ $i }}-words" class="form-control" maxlength="255" value="{{ $line['description'] ?? '' }}"></div>
    <div class="k-asked__sku"><label for="line-{{ $i }}-sku">{{ translate('their_number_for_it') }}</label><input type="text" name="items[{{ $i }}][sku]" id="line-{{ $i }}-sku" class="form-control" maxlength="120" dir="ltr" value="{{ $line['sku'] ?? '' }}"></div>
    <div class="k-asked__many"><label for="line-{{ $i }}-many">{{ translate('how_many') }} *</label><input type="number" name="items[{{ $i }}][qty_ordered]" id="line-{{ $i }}-many" class="form-control" min="1" value="{{ $line['qty_ordered'] ?? 1 }}" required inputmode="numeric" data-k-pieces></div>
    <div class="k-asked__cost"><label for="line-{{ $i }}-cost">{{ translate('one_costs') }}</label><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="items[{{ $i }}][unit_cost]" id="line-{{ $i }}-cost" class="form-control" min="0" value="{{ $line['unit_cost'] ?? 0 }}" inputmode="decimal"></div>
    <button type="button" class="k-round k-round--small remove-line" aria-label="{{ translate('take_this_line_away') }}"><x-k.icon name="close" :size="16" /></button>
</li>
