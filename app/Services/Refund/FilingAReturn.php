<?php

namespace App\Services\Refund;

use App\Enums\Wallet\MarketBalanceKind;
use App\Events\RefundEvent;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\User;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Storefront\RefundOrderMoney;
use App\Services\Wallet\MarketBalanceReader;
use App\User as GuardUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Takes a customer's request to send goods back, from the website, from the app and from a guest's tracking page alike.
 *
 * Whoever calls has made sure that the line is theirs. The amount is the shop's own figure and never one that was sent: what the line gives back, or the part of it that
 * the pieces are worth. The line is held while the pieces that are left are counted, so two requests that arrive together never ask for the same piece.
 */
final class FilingAReturn
{
    public function __construct(
        private readonly PiecesOfALine $pieces,
        private readonly ExchangeOfAReturn $exchange,
        private readonly RefundClaims $claims,
        private readonly RefundOrderMoney $money,
        private readonly TheOrdersLoyaltyReward $reward,
        private readonly MarketBalanceReader $balances,
    ) {
    }

    /**
     * @param array{refund_reason?: ?string, reason_code?: ?string, quantity?: int|string|null, wanted?: ?string, wanted_variant?: ?string} $asked
     * @param list<UploadedFile> $images
     * @param User|GuardUser|null $customer nobody for a guest, who has neither points nor a wallet
     *
     * @throws ReturnNotTaken
     */
    public function file(OrderDetail $line, User|GuardUser|null $customer, array $asked, array $images = []): RefundRequest
    {
        $quantity = $this->quantityOf(line: $line, asked: $asked);
        $this->refuseWherePointsAreSpent(line: $line, customer: $customer, quantity: $quantity);
        $amount = $this->pieces->worthOfTheNext(line: $line, quantity: $quantity ?? (int) $line->qty);
        $order = Order::query()->findOrFail($line->order_id);
        if ($refusal = WhenACustomerMayAskForARefund::whyNot(order: $order, line: $line)) {
            throw ReturnNotTaken::because($refusal);
        }
        $wanted = $this->whatIsWanted(line: $line, asked: $asked, quantity: $quantity ?? (int) $line->qty);

        $refund = new RefundRequest();
        $refund->forceFill([
            'order_details_id' => $line->id,
            'customer_id' => $customer?->id ?? 0,
            'status' => 'pending',
            'amount' => $amount,
            'product_id' => $line->product_id,
            'order_id' => $line->order_id,
            'refund_reason' => ReasonsForAReturn::toKeep(code: $asked['reason_code'] ?? null, written: $asked['refund_reason'] ?? null),
            ...$this->money->of(order: $order, table: 'refund_requests'),
            ...array_filter([
                'quantity' => $quantity,
                'reason_code' => $asked['reason_code'] ?? null,
                'is_guest' => $customer === null ? 1 : null,
                ...$wanted,
            ], static fn (mixed $value): bool => $value !== null),
        ]);
        if ($images !== []) {
            $refund->images = PicturesOfAReturn::keep($images);
        }

        DB::transaction(fn () => $quantity === null ? $this->claimTheLine(line: $line, refund: $refund) : $this->claimThePieces(line: $line, refund: $refund, quantity: $quantity));

        $line->refresh();
        event(new RefundEvent(status: 'refund_request', order: Order::query()->find($line->order_id), refund: $refund, orderDetails: $line));

        return $refund;
    }

    private function claimTheLine(OrderDetail $line, RefundRequest $refund): void
    {
        if (!$this->claims->claimLineForARequest($line->id)) {
            throw ReturnNotTaken::itWasAskedForAlready();
        }

        $refund->save();
    }

    private function claimThePieces(OrderDetail $line, RefundRequest $refund, int $quantity): void
    {
        DB::table('order_details')->where('id', $line->id)->lockForUpdate()->value('id');
        $held = OrderDetail::query()->findOrFail($line->id);
        if ($this->pieces->left($held) < $quantity) {
            throw ReturnNotTaken::itWasAskedForAlready();
        }

        // Another request may have taken pieces since: what is left of the line, and so what these are worth, is read again while it is held.
        $refund->amount = $this->pieces->worthOfTheNext(line: $held, quantity: $quantity);
        $refund->save();
        DB::table('order_details')->where('id', $line->id)->update(['refund_request' => 1, 'updated_at' => now()]);
    }

    /**
     * How many pieces are asked back, or null for the whole line as it always was. An app that knows nothing of pieces names none and asks for every one that is left.
     *
     * @param array<string, mixed> $asked
     */
    private function quantityOf(OrderDetail $line, array $asked): ?int
    {
        $left = $this->pieces->left($line);
        if ($left < 1) {
            throw ReturnNotTaken::itWasAskedForAlready();
        }
        if (!PiecesOfALine::mayBeSplit()) {
            return null;
        }

        $quantity = isset($asked['quantity']) && $asked['quantity'] !== '' ? (int) $asked['quantity'] : $left;
        if ($quantity < 1 || $quantity > $left) {
            throw ReturnNotTaken::because(translate('so_many_pieces_are_not_left_to_send_back'));
        }

        return $quantity;
    }

    /**
     * @param array<string, mixed> $asked
     * @return array{wanted?: string, wanted_variant?: ?string}
     */
    private function whatIsWanted(OrderDetail $line, array $asked, int $quantity): array
    {
        if (($asked['wanted'] ?? null) !== ExchangeOfAReturn::ANOTHER_ONE) {
            return [];
        }
        $variant = ($asked['wanted_variant'] ?? '') === '' ? null : (string) $asked['wanted_variant'];
        if (!$this->exchange->mayBeChosen(line: $line, variant: $variant, quantity: $quantity)) {
            throw ReturnNotTaken::because(translate('this_one_is_not_there_any_more_choose_another_or_ask_for_the_money'));
        }

        return ['wanted' => ExchangeOfAReturn::ANOTHER_ONE, 'wanted_variant' => $variant];
    }

    private function refuseWherePointsAreSpent(OrderDetail $line, User|GuardUser|null $customer, ?int $quantity): void
    {
        $ofTheLine = $this->reward->pointsOfTheLine($this->reward->rowForOrderLine($line->id));
        $wanted = $quantity === null || $ofTheLine <= 0 ? $ofTheLine : ceil($ofTheLine * $quantity / max(1, (int) $line->qty));

        if ($customer !== null && WhenARefundWouldTakePointsBelowZero::refusesTheRefund(
            held: (float) $this->balances->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $customer, orderId: $line->order_id),
            wanted: $wanted,
        )) {
            throw ReturnNotTaken::itsPointsAreSpent();
        }
    }
}
