<?php

namespace App\Services\Payments\Panel;

use App\Contracts\Repositories\PaymentAccountCheckRepositoryInterface;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\TestedAccount;

/** Whether an account would take a payment, asked as if it were switched on. No provider is called, no money moves and nothing is kept. */
final class TestOfAnAccount
{
    public function __construct(private readonly PaymentSettings $settings, private readonly PaymentAccountCheckRepositoryInterface $checks)
    {
    }

    public function of(AccountCard $account, SettingsContent $content, PaymentContext $context): TestedAccount
    {
        $asIfOn = $content->with(section: SettingsContent::ACCOUNTS, key: (string) $account->id, row: ['on' => true]);
        $decision = $this->settings->decideEach(content: $asIfOn, contexts: [$context->forGateway($account->gateway)])[0];
        $taken = collect($decision->offers)->firstWhere('gateway', $account->gateway);

        return new TestedAccount(
            context: $context,
            check: $this->checks->lastOf(accountIds: [$account->id])[$account->id] ?? null,
            isConfirmed: $account->isVerified,
            taken: $taken,
            isThisOne: $taken?->accountId === $account->id,
            against: array_values(array_filter(
                $decision->excluded,
                static fn (RoutingExclusion $left): bool => $left->gateway === $account->gateway && in_array($left->accountId, [null, $account->id], true),
            )),
        );
    }
}
