<?php

namespace App\Services\Storefront;

use App\Models\Chatting;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Wallet\MarketBalanceReader;
use App\User as GuardUser;

/**
 * The few figures a customer finds beside the rooms of his account: what he ordered, what he holds, and what waits for him. Counted once for a page, however many parts of it ask.
 */
final class AccountAtAGlance
{
    /** @var array<int, array{orders: int, unread: int, tickets: int, wallet: float|null, points: int|null}> */
    private array $counted = [];

    public function __construct(private readonly MarketBalanceReader $balances)
    {
    }

    /** @return array{orders: int, unread: int, tickets: int, wallet: float|null, points: int|null} `wallet` and `points` are null where the shop does not offer them. */
    public function of(User|GuardUser $customer): array
    {
        return $this->counted[$customer->id] ??= [
            'orders' => Order::query()->where(['customer_id' => $customer->id, 'is_guest' => '0'])->count(),
            'unread' => Chatting::query()->where(['user_id' => $customer->id, 'sent_by_customer' => 0, 'seen_by_customer' => 0])->count(),
            'tickets' => SupportTicket::query()->where('customer_id', $customer->id)->where(fn ($ticket) => $ticket->where('status', '!=', 'close')->orWhereNull('status'))->count(),
            'wallet' => getWebConfig(name: 'wallet_status') == 1 ? (float) $this->balances->wallet($customer) : null,
            'points' => getWebConfig(name: 'loyalty_point_status') == 1 ? (int) $this->balances->points($customer) : null,
        ];
    }
}
