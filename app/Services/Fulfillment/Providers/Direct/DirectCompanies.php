<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\DirectAccount;
use App\Services\Fulfillment\Support\ProviderConfig;

/** Which class speaks for which company and service, as `config/fulfillment.php` declares them under `desks`. A third company is an entry there. */
class DirectCompanies
{
    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(array_filter((array) config('fulfillment.providers'), static fn (array $entry): bool => isset($entry['desks'])));
    }

    public function book(string $code): DirectAccounts
    {
        return app(config('fulfillment.providers.' . $code . '.account_book'));
    }

    public function account(int $id): ?ProviderConfig
    {
        $code = DirectSchema::ready() ? DirectAccount::whereKey($id)->value('provider') : null;

        return $code === null ? null : $this->book($code)->account($id);
    }

    /** @throws DirectRefusal */
    public function accountOrRefuse(int $id): ProviderConfig
    {
        return $this->account($id) ?? throw DirectRefusal::because('provider_account_missing');
    }

    /** @throws DirectRefusal where the switch is shut */
    public function opened(int $id, DirectSwitch $switch): ProviderConfig
    {
        $account = $this->accountOrRefuse($id);
        $this->book($account->provider->code())->mustBeOpen($account, $switch);

        return $account;
    }

    public function desk(ProviderConfig $account): CompanyDesk
    {
        return app(config('fulfillment.providers.' . $account->provider->code() . '.desks.' . $account->string('service')));
    }

    /** @throws DirectRefusal where no goods of the shop stand with this service */
    public function warehouse(ProviderConfig $account): KeepsGoods
    {
        $desk = $this->desk($account);

        return $desk instanceof KeepsGoods ? $desk : throw DirectRefusal::because('direct_no_goods_stand_there');
    }

    public function places(ProviderConfig $account): DirectPlaces
    {
        return app(config('fulfillment.providers.' . $account->provider->code() . '.places'));
    }
}
