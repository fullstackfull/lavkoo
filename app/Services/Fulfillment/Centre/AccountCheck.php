<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderRegistry;

/** One look at an account with its own keys. It reads, makes nothing at the company, and is never part of saving. */
final readonly class AccountCheck
{
    public function __construct(private ProviderRegistry $registry)
    {
    }

    public function look(StandingOfAnAccount $standing): ConnectionTestResult
    {
        $result = $this->ask($standing);
        if ($standing->row !== null) {
            CarrierAccountBook::of($standing->account->provider)->noteCheck(id: $standing->account->id, passed: $result->ok, said: $result->message);
        }

        return $result;
    }

    private function ask(StandingOfAnAccount $standing): ConnectionTestResult
    {
        $identity = $this->registry->identity($standing->account->provider);
        if ($identity === null || $standing->config === null) {
            return new ConnectionTestResult(ok: false, message: translate('this_company_has_no_link_built_yet'));
        }
        try {
            return $this->registry->adapter($identity, $standing->config->account())->testConnection();
        } catch (ProviderUnavailableException $refusal) {
            return new ConnectionTestResult(ok: false, message: $refusal->getMessage());
        }
    }
}
