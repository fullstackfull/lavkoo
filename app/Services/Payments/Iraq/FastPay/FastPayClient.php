<?php

namespace App\Services\Payments\Iraq\FastPay;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** The four calls this shop makes to FastPay and no others. Each carries the store and its password in its body; nothing is sent twice by itself and nothing is logged. */
final class FastPayClient
{
    /** @param array<string, mixed> $payment */
    public function begin(AccountInUse $account, array $payment): ProviderReply
    {
        return $this->ask(account: $account, what: 'initiation', body: $payment);
    }

    public function payment(AccountInUse $account, string $order): ProviderReply
    {
        return $this->ask(account: $account, what: 'validate', body: ['order_id' => $order]);
    }

    public function giveBack(AccountInUse $account, string $order, int $dinars, string $mobile): ProviderReply
    {
        return $this->ask(account: $account, what: 'refund', body: [
            'order_id' => $order,
            'amount' => $dinars,
            'refund_secret_key' => $account->secret(FastPayAccount::REFUND_SECRET),
            'msisdn' => $mobile,
        ]);
    }

    public function refund(AccountInUse $account, string $order): ProviderReply
    {
        return $this->ask(account: $account, what: 'refund/validation', body: ['order_id' => $order]);
    }

    /** @param array<string, mixed> $body */
    private function ask(AccountInUse $account, string $what, array $body): ProviderReply
    {
        $address = FastPayAccount::addressOf(account: $account) . config('fastpay.path') . '/' . $what;

        return ProviderReply::to(static fn (PendingRequest $fastPay): Response => $fastPay->asJson()->post($address, [
            'store_id' => FastPayAccount::storeOf(account: $account),
            'store_password' => $account->secret(FastPayAccount::PASSWORD),
            ...$body,
        ]));
    }
}
