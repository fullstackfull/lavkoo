<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;

/**
 * Goods that come back from the customer. The contract has no operation for it: it is a shipment from the customer to the shop, under the type of service
 * the agreement names for it (`return_product_type`). It is asked for by a step of the shared book, booked like a parcel and looked for like one, and it says
 * nothing of money.
 */
class AramexReturns
{
    public function __construct(
        private readonly AramexBooking $booking,
        private readonly AramexTracking $tracking,
        private readonly AramexPlanner $planner,
        private readonly DirectParcels $book,
        private readonly UnitsOfAnOrder $units,
        private readonly MoneyOfOwnGoods $money,
        private readonly StepsOfAParcel $steps,
    ) {
    }

    /** An ask of a person is the approval of that person. */
    public function take(AramexAccount $account, ProviderFulfillment $sent, CarrierParcelStep $step): DeskAnswer
    {
        try {
            $account->mustLet(CarrierOperation::BookReturn, $step->asked_by !== null);
            $account->mustBeInRole(CarrierRole::Returning);
            $account->mustTakeBookings();
            $return = $this->book->keepReturn($step, $sent, $this->factsOf($account, $sent, $step));
        } catch (NotDone $refusal) {
            return DeskAnswer::refused($refusal->getMessage());
        }

        return self::answerOf($this->booking->send($return, $account));
    }

    /** It makes nothing, so it goes on where new returns are closed, as long as steps may be read. */
    public function lookForIt(DirectParcel $return): DeskAnswer
    {
        $answer = self::answerOf($this->booking->lookForIt($return, $this->accountOf($return)));
        $this->steps->learned($return->returnStep, $answer);

        return $answer;
    }

    /** Keeps the newest word of Aramex beside the return. Goods are in the shop again when somebody there counted them, not when a word says so. */
    public function refresh(DirectParcel $return): void
    {
        $return->booking_state === DirectParcel::ASKED ? $this->lookForIt($return) : $this->tracking->read($return, $this->accountOf($return));
    }

    /** @return array<string, mixed> @throws DirectRefusal */
    private function factsOf(AramexAccount $account, ProviderFulfillment $sent, CarrierParcelStep $step): array
    {
        $order = Order::findOrFail($sent->order_id);
        $units = array_map(intval(...), $step->units ?? []);
        // All of it is the box that was measured when it left. Of a part nobody knows the box.
        $isWhole = $this->units->of($sent)->pluck('quantity', 'order_detail_id')->all() == $units;
        $plan = $this->book->planned(
            order: $order, account: $account->config, placeCode: (string) CarrierParcel::where('provider_fulfillment_id', $sent->id)->value('leaves_from'),
            box: $isWhole ? $this->planner->boxOf($sent) : new BoxOfAParcel(), lines: $this->units->linesOf($order), units: $units,
            money: $this->money->withoutCash($this->money->moneyOf($order, $sent, $account->config)), isReturn: true,
        );

        return $this->planner->factsOfAReturn($plan);
    }

    private static function answerOf(SubmissionResult $result): DeskAnswer
    {
        return match (true) {
            $result->isAccepted() => DeskAnswer::done($result->trackingNumber),
            $result->outcome === SubmissionResult::AMBIGUOUS => DeskAnswer::unknown($result->message),
            default => DeskAnswer::refused($result->message),
        };
    }

    private function accountOf(DirectParcel $return): AramexAccount
    {
        return $return->isReturn() ? AramexAccount::numbered($return->account_id) : throw DirectRefusal::because('direct_this_ability_is_closed');
    }
}
