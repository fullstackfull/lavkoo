<?php

namespace App\Services\Profiles\Credit;

use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Profiles\ProfileSettingWords;

/** The orders a person brought, one on a row, for the administration alone. No customer stands in it. */
class CreditSheet
{
    public function __construct(private readonly CreditFigures $figures, private readonly ProfileLinks $links)
    {
    }

    /** @return list<string> */
    public function headings(): array
    {
        return [translate('order_number'), translate('date'), translate('came_by'), translate('link_or_coupon'), translate('Status'), translate('paid_for_the_products'), translate('currency'), translate('it_counts')];
    }

    /**
     * @param list<string>|null $countries
     * @return iterable<list<mixed>>
     */
    public function rows(PublicProfile $profile, int $days, ?array $countries): iterable
    {
        $links = $profile->links()->get()->mapWithKeys(fn (ProfileLink $link): array => [$link->id => $this->links->shortAddress($link)]);
        foreach ($this->figures->each($profile, $days, $countries) as $order) {
            yield [
                (int) $order->order_id, $order->created_at, ProfileSettingWords::cameBy($order->basis), $order->basis === OrderCredit::BY_CODE ? $order->coupon_code : $links->get($order->link_id),
                ProfileSettingWords::stateOfAnOrder($order->order_status), Money::of(number_format(orderAmount(order: $order, amount: $order->is_lost ? 0 : $order->sale), 4, '.', '')), orderCurrencyCode(order: $order), $order->is_lost ? translate('No') : translate('Yes'),
            ];
        }
    }
}
