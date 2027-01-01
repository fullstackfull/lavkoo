<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\PayPlans\Data\GoodsPriced;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use Brick\Math\BigDecimal;

/** Whether the conditions of the shop leave a gateway under a price. They are asked after the engine and can only take away. */
final class WhatNarrows
{
    /** @param list<GoodsPriced> $goods */
    public function allows(PlanSettings $settings, string $gateway, string $amount, array $goods): bool
    {
        $says = $settings->of(gateway: $gateway);

        return $this->isOfToday(from: $says['from'], until: $says['until'])
            && ($says['min'] === null || BigDecimal::of($amount)->isGreaterThanOrEqualTo($says['min']))
            && ($says['max'] === null || BigDecimal::of($amount)->isLessThanOrEqualTo($says['max']))
            && collect($goods)->every(fn (GoodsPriced $one): bool => $this->allowsTheGoods(says: $says, goods: $one));
    }

    /** True where anything but the two switches is set. */
    public function isNarrowed(PlanSettings $settings, string $gateway): bool
    {
        $conditions = array_diff_key($settings->of(gateway: $gateway), array_flip(PlanSettings::PLACES));

        return $conditions !== array_diff_key(PlanSettings::NOTHING, array_flip(PlanSettings::PLACES));
    }

    private function isOfToday(?string $from, ?string $until): bool
    {
        $today = now()->toDateString();

        return ($from === null || $from <= $today) && ($until === null || $today <= $until);
    }

    /** @param array<string, mixed> $says */
    private function allowsTheGoods(array $says, GoodsPriced $goods): bool
    {
        if (($says['offers'] === 'only' && !$goods->isOnOffer) || ($says['offers'] === 'never' && $goods->isOnOffer)) {
            return false;
        }

        $facts = ['categories' => $goods->categories, 'products' => [$goods->product], 'sellers' => [$goods->seller]];
        foreach ($facts as $list => $numbers) {
            if (array_intersect($says['never'][$list], $numbers) !== [] || ($says['only'][$list] !== [] && array_intersect($says['only'][$list], $numbers) === [])) {
                return false;
            }
        }

        return true;
    }
}
