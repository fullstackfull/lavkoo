{{--
    What both panels ask when an order is marked returned or failed, in the template their status dialog draws (`js/admin/order.js`, `js/vendor/order.js`).
    There is no template where the shop has every returned order go straight back on the shelf.
--}}
@if (app(\App\Services\Marketplace\GoodsThatCameBack::class)->waitForALook())
    <div id="are-the-goods-fit-for-sale" data-statuses="{{ implode(',', \App\Services\Marketplace\GoodsThatCameBack::STATUSES) }}">
        <template data-confirm-fields>
            <label class="form-label fs-12" for="goods-are-fit-for-sale">{{ translate('are_the_goods_here_and_fit_for_sale') }}</label>
            <select class="form-control form-select" id="goods-are-fit-for-sale" name="{{ \App\Services\Marketplace\GoodsThatCameBack::FIELD }}">
                <option value="0" selected>{{ translate('not_yet_keep_them_off_the_shelf_until_they_are_looked_at') }}</option>
                <option value="1">{{ translate('they_are_here_whole_and_unopened_put_them_back_on_the_shelf') }}</option>
            </select>
        </template>
    </div>
@endif
