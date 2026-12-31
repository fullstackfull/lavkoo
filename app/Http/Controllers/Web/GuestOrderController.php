<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\ReturnRequestRules;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Services\Address\StorefrontAddressService;
use App\Services\Refund\CancellationByItsCustomer;
use App\Services\Refund\FilingAReturn;
use App\Services\Refund\GuestOrderKey;
use App\Services\Refund\ReturnNotTaken;
use App\Services\Refund\ReturnsOfACustomer;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A guest calls their order off, or sends something of it back, after they have shown the code that went to the contact of the order. */
class GuestOrderController extends Controller
{
    private const SESSION = 'guest_order_keys';

    public function __construct(private readonly GuestOrderKey $keys, private readonly StorefrontAddressService $addresses)
    {
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $asked = $request->validate(['order_id' => ['required', 'integer'], 'phone_number' => ['required', 'string', 'max:40']]);
        $order = Order::query()->find($asked['order_id']);
        if ($order === null || !GuestOrderKey::isOffered($order) || !$this->addresses->orderWasPlacedWithPhone(order: $order, phone: $asked['phone_number'])) {
            Toastr::error(translate('invalid_Order_Id_or_phone_Number'));

            return back();
        }

        $sent = $this->keys->send($order);
        if ($sent === GuestOrderKey::NOT_SENT) {
            Toastr::error(translate('the_code_could_not_be_sent_so_write_to_the_shop'));

            return back();
        }
        $sent === GuestOrderKey::SENT ? Toastr::success(translate('we_sent_you_a_code')) : Toastr::warning(translate('wait_a_little_before_you_ask_for_another_code'));
        session()->put(self::SESSION . ".{$order->id}", session(self::SESSION . ".{$order->id}", ''));

        return redirect()->route('guest-order.show', ['id' => $order->id]);
    }

    public function show(string $id, ReturnsOfACustomer $returns, CancellationByItsCustomer $cancellation): View|RedirectResponse
    {
        $order = Order::with(['details.productAllStatus', 'details.product'])->find($id);
        if ($order === null || session(self::SESSION . ".{$id}") === null || !GuestOrderKey::isOffered($order)) {
            return redirect()->route('track-order.index');
        }
        $isOpen = $this->isOpen($order);
        $requests = $isOpen ? RefundRequest::query()->where(['order_id' => $order->id, 'is_guest' => 1])->latest('id')->get()->groupBy('order_details_id') : collect();

        return view('web-views.order.guest-order', [
            'order' => $order,
            'isOpen' => $isOpen,
            'sentTo' => $isOpen ? [] : $this->keys->whereItGoes($order),
            'mayBeCalledOff' => $isOpen && $cancellation->isPossible($order),
            'requests' => $requests,
            'told' => $order->details->mapWithKeys(static fn (OrderDetail $line): array => [$line->id => $requests->has($line->id) ? $returns->of(line: $line, requests: $requests[$line->id]) : []]),
        ]);
    }

    public function enterCode(Request $request, string $id): RedirectResponse
    {
        $order = Order::query()->findOrFail($id);
        $key = $this->keys->openWith(order: $order, code: (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code']);
        $key === null ? Toastr::error(translate('this_code_is_not_right_or_no_longer_good')) : session()->put(self::SESSION . ".{$id}", $key);

        return redirect()->route('guest-order.show', ['id' => $id]);
    }

    public function callOff(string $id, CancellationByItsCustomer $cancellation): RedirectResponse
    {
        $order = $this->openOrder($id);
        $cancellation->cancel(order: $order, customerId: (int) $order->customer_id)
            ? Toastr::success(translate('successfully_canceled'))
            : Toastr::error(translate('status_not_changable_now'));

        return redirect()->route('guest-order.show', ['id' => $id]);
    }

    public function sendBack(Request $request, string $id, FilingAReturn $filing): RedirectResponse
    {
        $order = $this->openOrder($id);
        $asked = $request->validate([
            'order_details_id' => ['required', 'integer'],
            'refund_reason' => ['nullable', 'required_without:reason_code', 'string', 'max:5000'],
            'images.*' => getRulesStringForImageValidation(rules: ['nullable'], skipMimes: ['.svg'], maxSize: getFileUploadMaxSize(unit: 'kb'), isDisallowed: true),
            ...ReturnRequestRules::all(),
        ]);

        try {
            $filing->file(line: $order->details()->findOrFail($asked['order_details_id']), customer: null, asked: $asked, images: $request->file('images') ?? []);
            Toastr::success(translate('refund_requested_successful!!'));
        } catch (ReturnNotTaken $refusal) {
            Toastr::error($refusal->getMessage());
        }

        return redirect()->route('guest-order.show', ['id' => $id]);
    }

    private function openOrder(string $id): Order
    {
        $order = Order::query()->findOrFail($id);
        abort_unless($this->isOpen($order), 403);

        return $order;
    }

    private function isOpen(Order $order): bool
    {
        return $this->keys->opens(order: $order, key: session(self::SESSION . ".{$order->id}"));
    }
}
