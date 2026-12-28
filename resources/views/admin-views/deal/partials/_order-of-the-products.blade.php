{{-- In which order a deal shows its products. Pass $kind ("flash-deal"), $type (the setting), $order (what is kept) and $byItself (what happens when nothing is chosen). --}}
@php
    $isOwn = ($order->custom_sorting_status ?? null) == 1;
    $sortings = [
        'latest_created' => ['latest-created', translate('sort_by_latest_created')],
        'first_created' => ['first-created', translate('sort_by_first_created')],
        'most_order' => ['most-order', translate('sort_by_most_order')],
        'reviews_count' => ['reviews-count', translate('sort_by_reviews_count')],
        'rating' => ['ratings', translate('sort_by_average_ratings')],
        'a_to_z' => ['alphabetic-order', translate('sort_by_Alphabetical') . ' (A – Z)'],
        'z_to_a' => ['alphabetic-order-reverse', translate('sort_by_Alphabetical') . ' (Z – A)'],
    ];
    $soldOut = ['desc' => ['show-in-last', translate('show_them_last')], 'hide' => ['remove-product', translate('do_not_show_them')], 'default' => ['default', translate('leave_them_where_they_are')]];
    $closed = ['desc' => ['last', translate('show_them_last')], 'hide' => ['remove', translate('do_not_show_them')], 'default' => ['default', translate('leave_them_where_they_are')]];
@endphp
<x-k.dialog id="prioritySetModal" :title="translate('priority_settings')" :lead="translate('the_order_a_customer_finds_the_products_of_a_deal_in')">
    <form action="{{ route('admin.business-settings.priority-setup.update-by-type') }}" method="post" class="k-order-of">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="modal-body {{ $kind }}">
            <div class="k-choices">
                <div class="k-choice">
                    <label class="switcher"><input type="checkbox" id="{{ $kind }}-default-sorting" class="switcher_input switcher-input-js" data-parent-class="{{ $kind }}" data-from="default-sorting" {{ $isOwn ? '' : 'checked' }}><span class="switcher_control"></span></label>
                    <label class="k-choice__name" for="{{ $kind }}-default-sorting">{{ translate('use_default_sorting_list') }}</label>
                    <p>{{ $byItself }}</p>
                </div>
                <div class="k-choice">
                    <label class="switcher"><input type="checkbox" id="{{ $kind }}-custom-sorting" class="switcher_input switcher-input-js" name="custom_sorting_status" value="1" data-parent-class="{{ $kind }}" data-from="custom-sorting" {{ $isOwn ? 'checked' : '' }}><span class="switcher_control"></span></label>
                    <label class="k-choice__name" for="{{ $kind }}-custom-sorting">{{ translate('use_custom_sorting_list') }}</label>
                    <p>{{ translate('you_can_sorting_this_section_by_others_way') }}</p>
                </div>
            </div>
            <div class="custom-sorting-radio-list k-order-of__own {{ $isOwn ? '' : 'd--none' }}">
              <div>
                <fieldset>
                    <legend>{{ translate('what_stands_first') }}</legend>
                    @foreach ($sortings as $sorting => [$id, $name])
                        <label for="{{ $kind }}-sort-by-{{ $id }}"><input type="radio" class="form-check-input radio--input" name="sort_by" value="{{ $sorting }}" id="{{ $kind }}-sort-by-{{ $id }}" {{ ($order?->sort_by ?? 'most_order') == $sorting ? 'checked' : '' }}><span>{{ $name }}</span></label>
                    @endforeach
                </fieldset>
                <div>
                    <fieldset>
                        <legend>{{ translate('products_that_are_sold_out') }}</legend>
                        @foreach ($soldOut as $choice => [$id, $name])
                            <label for="{{ $id }}"><input type="radio" class="check-box form-check-input radio--input" name="out_of_stock_product" value="{{ $choice }}" data-parent-class="{{ $kind }}" id="{{ $id }}" {{ ($order?->out_of_stock_product ?? 'default') == $choice ? 'checked' : '' }}><span>{{ $name }}</span></label>
                        @endforeach
                    </fieldset>
                    <fieldset>
                        <legend>{{ translate('products_of_shops_that_are_closed_for_now') }}</legend>
                        @foreach ($closed as $choice => [$id, $name])
                            <label for="{{ $kind }}-temporary-close-{{ $id }}"><input type="radio" class="form-check-input radio--input" name="temporary_close_sorting" value="{{ $choice }}" data-parent-class="{{ $kind }}" id="{{ $kind }}-temporary-close-{{ $id }}" {{ ($order?->temporary_close_sorting ?? 'default') == $choice ? 'checked' : '' }}><span>{{ $name }}</span></label>
                        @endforeach
                    </fieldset>
                </div>
              </div>
            </div>
        </div>
        <footer class="modal-footer"><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></footer>
    </form>
</x-k.dialog>
