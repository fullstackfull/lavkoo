<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Services\Payments\PayPlans\Data\PlanChange;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use Illuminate\Support\Arr;

/** What two settings of a market say differently, field by field, and how the changes of one employee are put on those of another. */
final class PlanDifference
{
    private const ORDER = 'order';

    private const FIELDS = [
        'product', 'cart', 'min', 'max', 'from', 'until', 'offers', 'only.categories', 'only.products', 'only.sellers', 'never.categories', 'never.products', 'never.sellers',
    ];

    /** @return list<PlanChange> */
    public function between(PlanSettings $before, PlanSettings $after): array
    {
        $changes = [];
        foreach (self::gatewaysOf($before, $after) as $gateway) {
            [$was, $is] = [$before->of(gateway: $gateway), $after->of(gateway: $gateway)];
            $own = [];
            foreach (self::FIELDS as $field) {
                if (Arr::get($was, $field) !== Arr::get($is, $field)) {
                    $own[] = new PlanChange(gateway: $gateway, field: $field, from: Arr::get($was, $field), to: Arr::get($is, $field));
                }
            }
            // To hide what nobody had decided about changes no page, and is a decision all the same.
            if ($own === [] && $before->isDecided(gateway: $gateway) !== $after->isDecided(gateway: $gateway)) {
                $own[] = new PlanChange(gateway: $gateway, field: 'product', from: null, to: $is['product']);
            }
            array_push($changes, ...$own);
        }
        if ($before->order !== $after->order) {
            $changes[] = new PlanChange(gateway: null, field: self::ORDER, from: $before->order, to: $after->order);
        }

        return $changes;
    }

    /**
     * The changes from $base to $mine on top of $theirs. What both changed stays as it is in force and is named.
     *
     * @return array{content: PlanSettings, conflicts: list<PlanChange>}
     */
    public function bringOver(PlanSettings $base, PlanSettings $theirs, PlanSettings $mine): array
    {
        $content = $theirs;
        $conflicts = [];
        foreach ($this->between(before: $base, after: $mine) as $change) {
            [$was, $is] = [self::valueIn(settings: $base, change: $change), self::valueIn(settings: $theirs, change: $change)];
            if ($was !== $is && $is !== $change->to) {
                $conflicts[] = new PlanChange(gateway: $change->gateway, field: $change->field, from: $is, to: $change->to);
                continue;
            }
            $content = $change->gateway === null ? $content->ordered(order: $change->to) : $this->put(settings: $content, change: $change);
        }

        return ['content' => $content, 'conflicts' => $conflicts];
    }

    private function put(PlanSettings $settings, PlanChange $change): PlanSettings
    {
        $says = $settings->of(gateway: $change->gateway);
        Arr::set($says, $change->field, $change->to);

        return $settings->with(gateway: $change->gateway, says: $says);
    }

    private static function valueIn(PlanSettings $settings, PlanChange $change): mixed
    {
        return $change->gateway === null ? $settings->order : Arr::get($settings->of(gateway: $change->gateway), $change->field);
    }

    /** @return list<string> */
    private static function gatewaysOf(PlanSettings ...$settings): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (PlanSettings $one): array => array_map(strval(...), array_keys($one->gateways)), $settings))));
    }
}
