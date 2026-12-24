{{--
    The reason a cancellation asks for when it pays the customer back, in the template that the status dialog draws (`js/admin/order.js`).
    There is no template for an order whose cancellation pays nothing back, or while the panel asks nothing again: the dialog is then the one
    it always was. The reason goes in the field `App\Services\Approvals\RefundApproval` reads.
--}}
@if (app(\App\Services\Approvals\RefundApproval::class)->cancellingAsksWhy(order: $order))
    <div id="why-this-order-is-cancelled">
        <template data-confirm-fields>
            <label class="form-label fs-12" for="order-cancellation-reason">{{ translate('type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer') }}</label>
            <textarea class="form-control form-control-sm mb-1"
                      id="order-cancellation-reason"
                      name="{{ \App\Services\Approvals\SecondApprover::REASON_FIELD }}"
                      rows="2"
                      maxlength="{{ \App\Services\Approvals\SecondApprover::LONGEST_REASON }}"></textarea>
            <x-k.second-approver action="refund" :words="false" />
        </template>
    </div>
@endif
