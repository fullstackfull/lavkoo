<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;

/**
 * What one account can really do at OTO, out of what OTO itself answered on it, and otherwise out of the plan it says it is on.
 *
 * "Written in the documentation" is never shown as "works": until a question has been answered on this account it is not tested. Looking at this makes
 * no order, no parcel and no call.
 */
class OtoAbilities
{
    public const AVAILABLE = 'available';
    public const NEEDS_SETUP = 'needs_setup';
    public const NEEDS_PLAN = 'needs_plan';
    public const NOT_SUPPORTED = 'not_supported';
    public const NOT_TESTED = 'not_tested';

    /** What OTO offers and this shop leaves alone on purpose: each spends, moves money, changes a contract or leads somewhere the shop does not go. */
    public const LEFT_ALONE = ['buy_credit', 'withdraw_collections', 'activate_a_contract', 'national_address_lookup'];

    /** @return array<string, array{state: string, plan: string, switch: string|null, since: string|null}> by operation */
    public function of(OtoAccount $account, ProviderConfig $config): array
    {
        $known = (array) $account->abilities;
        $plan = OtoPlan::named($account->package_name);
        $matrix = [];
        foreach (OtoOperation::cases() as $operation) {
            $learnt = (array) ($known[$operation->value] ?? []);
            $matrix[$operation->value] = [
                'state' => match (true) {
                    !$config->hasSecret(OtoAccounts::REFRESH_TOKEN) => self::NEEDS_SETUP,
                    isset($learnt['state']) => (string) $learnt['state'],
                    $plan !== null && !$plan->covers($operation->plan()) => self::NEEDS_PLAN,
                    default => self::NOT_TESTED,
                },
                'plan' => $operation->plan()->name,
                'switch' => $operation->switch()?->value,
                'since' => isset($learnt['since']) ? (string) $learnt['since'] : null,
            ];
        }
        foreach (self::LEFT_ALONE as $ability) {
            $matrix[$ability] = ['state' => self::NOT_SUPPORTED, 'plan' => '', 'switch' => null, 'since' => null];
        }

        return $matrix;
    }

    /** OTO refused this for the plan, and nobody has checked the account since. */
    public function isOutOfPlan(ProviderConfig $config, OtoOperation $operation): bool
    {
        $known = (array) OtoAccount::whereKey($config->accountId)->first(['id', 'abilities'])?->abilities;

        return ($known[$operation->value]['state'] ?? null) === self::NEEDS_PLAN;
    }

    public function learn(ProviderConfig $config, OtoOperation $operation, OtoAnswer $answer): void
    {
        $state = match ($answer->kind) {
            OtoAnswer::DONE => self::AVAILABLE,
            OtoAnswer::NEEDS_PLAN => self::NEEDS_PLAN,
            default => null,
        };
        if ($state === null) {
            return;
        }
        DB::transaction(static function () use ($config, $operation, $state): void {
            $account = OtoAccount::whereKey($config->accountId)->lockForUpdate()->first();
            $known = (array) $account?->abilities;
            if ($account === null || ($known[$operation->value]['state'] ?? null) === $state) {
                return;
            }
            $known[$operation->value] = ['state' => $state, 'since' => now()->toDateTimeString()];
            $account->forceFill(['abilities' => $known])->save();
        });
    }

    /** A person checked the account: what the plan refused is asked anew the next time somebody needs it, once. */
    public function forgetRefusals(int $accountId): void
    {
        DB::transaction(static function () use ($accountId): void {
            $account = OtoAccount::whereKey($accountId)->lockForUpdate()->first();
            $account?->forceFill(['abilities' => array_filter(
                (array) $account->abilities,
                static fn (array $learnt): bool => ($learnt['state'] ?? null) !== self::NEEDS_PLAN,
            )])->save();
        });
    }
}
