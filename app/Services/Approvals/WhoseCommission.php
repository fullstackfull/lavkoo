<?php

namespace App\Services\Approvals;

use App\Models\CommissionRule;
use App\Services\Marketplace\CommissionEngine;
use App\Services\Marketplace\WhatARuleIsFor;
use Illuminate\Http\Request;

/** Whose commission a request to the panel changes, by the names a person knows: a seller, or a rule as it stands today and what it is for. */
final class WhoseCommission
{
    private const RATE_OF_ONE_SELLER = 'admin.vendors.sales-commission-update';

    public static function namedIn(Request $request): ?string
    {
        $id = $request->route('id');

        return match (true) {
            $request->routeIs(self::RATE_OF_ONE_SELLER) => self::name(scope: CommissionEngine::SCOPE_VENDOR, id: $id),
            $id !== null => self::rule(rule: CommissionRule::query()->find($id)),
            default => self::name(scope: (string) $request->input('scope_type'), id: self::chosenIn(request: $request)),
        };
    }

    private static function rule(?CommissionRule $rule): ?string
    {
        if ($rule === null) {
            return null;
        }

        $rate = match ($rule->rate_type) {
            CommissionEngine::RATE_FIXED => amountWithoutCode(amount: $rule->fixed_amount),
            CommissionEngine::RATE_PERCENTAGE_PLUS_FIXED => (float) $rule->percentage . '% + ' . amountWithoutCode(amount: $rule->fixed_amount),
            default => (float) $rule->percentage . '%',
        };

        return implode(' · ', array_filter([$rule->label, $rate, self::name(scope: $rule->scope_type, id: $rule->scope_id)]));
    }

    private static function chosenIn(Request $request): mixed
    {
        return $request->input('scope.' . $request->input('scope_type')) ?? $request->input('scope_id');
    }

    private static function name(string $scope, mixed $id): ?string
    {
        return is_scalar($id) ? WhatARuleIsFor::one(scope: $scope, id: $id)['name'] ?? null : null;
    }
}
