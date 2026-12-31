<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\RefundStoreRequest;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Services\Address\StorefrontAddressService;
use App\Services\Refund\CancellationByItsCustomer;
use App\Services\Refund\FilingAReturn;
use App\Services\Refund\GuestOrderKey;
use App\Services\Refund\ReturnNotTaken;
use App\Services\Refund\ReturnsOfACustomer;
use App\Services\Refund\WhatAReturnMaySay;
use App\Services\Refund\WhenACustomerMayAskForARefund;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The customer's app for a guest: a code to the contact of the order, a key for it, and with the key calling the order off or sending something back. */
class GuestOrderController extends Controller
{
    public function __construct(private readonly GuestOrderKey $keys, private readonly StorefrontAddressService $addresses)
    {
    }

    public function sendCode(Request $request): JsonResponse
    {
        $order = $this->orderOf($request);
        if ($order === null || !GuestOrderKey::isOffered($order) || !is_string($request['phone_number']) || !$this->addresses->orderWasPlacedWithPhone(order: $order, phone: $request['phone_number'])) {
            return $this->refused(translate('answer_invalid_order_id_or_phone_number'));
        }

        return match ($this->keys->send($order)) {
            GuestOrderKey::SENT => response()->json(['message' => translate('we_sent_you_a_code'), 'sent_to' => $this->keys->whereItGoes($order)]),
            GuestOrderKey::WAIT => $this->refused(translate('wait_a_little_before_you_ask_for_another_code'), status: 429),
            default => $this->refused(translate('the_code_could_not_be_sent_so_write_to_the_shop')),
        };
    }

    public function open(Request $request): JsonResponse
    {
        $order = $this->orderOf($request);
        $key = $order === null || !is_scalar($request['code']) ? null : $this->keys->openWith(order: $order, code: (string) $request['code']);

        return $key === null ? $this->refused(translate('this_code_is_not_right_or_no_longer_good')) : response()->json(['key' => $key]);
    }

    public function show(Request $request, CancellationByItsCustomer $cancellation, WhatAReturnMaySay $form, ReturnsOfACustomer $returns): JsonResponse
    {
        $order = $this->openOrder($request);
        $requests = RefundRequest::query()->where(['order_id' => $order->id, 'is_guest' => 1])->latest('id')->get()->groupBy('order_details_id');

        return response()->json([
            'may_be_called_off' => $cancellation->isPossible($order),
            'lines' => $order->details->map(static fn (OrderDetail $line): array => [
                'id' => $line->id,
                'may_go_back' => $order->order_status === 'delivered' && WhenACustomerMayAskForARefund::daysOf($line) > 0 && WhenACustomerMayAskForARefund::whyNot(order: $order, line: $line) === null,
                ...$form->of($line),
                'requests' => $requests->has($line->id) ? $returns->of(line: $line, requests: $requests[$line->id]) : [],
            ])->all(),
        ]);
    }

    public function callOff(Request $request, CancellationByItsCustomer $cancellation): JsonResponse
    {
        $order = $this->openOrder($request);

        return $cancellation->cancel(order: $order, customerId: (int) $order->customer_id)
            ? response()->json(['message' => translate('order_canceled_successfully')])
            : $this->refused(translate('status_not_changeable_now'));
    }

    public function sendBack(RefundStoreRequest $request, FilingAReturn $filing): JsonResponse
    {
        $line = $this->openOrder($request)->details()->findOrFail($request['order_details_id']);

        try {
            $filing->file(line: $line, customer: null, asked: $request->validated(), images: $request->file('images') ?? []);
        } catch (ReturnNotTaken $refusal) {
            return $this->refused($refusal->getMessage());
        }

        return response()->json(['message' => translate('refunded_request_updated_successfully!!')]);
    }

    private function openOrder(Request $request): Order
    {
        $order = $this->orderOf($request);
        abort_unless($order !== null && $this->keys->opens(order: $order, key: $request['key']), 403);

        return $order;
    }

    private function orderOf(Request $request): ?Order
    {
        return ctype_digit((string) (is_scalar($request['order_id']) ? $request['order_id'] : '')) ? Order::query()->find($request['order_id']) : null;
    }

    private function refused(string $message, int $status = 403): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
