<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoAccount;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;

/** "Check the connection": is OTO there, does it know this account, and on which plan is it. Two reads; nothing is made and nothing is opened. */
class OtoAccountCheck
{
    public function __construct(
        private readonly OtoClient $client,
        private readonly OtoAbilities $abilities,
    ) {
    }

    public function check(ProviderConfig $config): ConnectionTestResult
    {
        $account = OtoAccount::findOrFail($config->accountId);
        try {
            if (!$this->client->isUp($config->account())) {
                return $this->kept($account, new ConnectionTestResult(ok: false, message: translate('oto_does_not_answer')), null);
            }
            $answer = $this->client->ask($config->account(), OtoOperation::AccountInfo);
        } catch (ProviderUnavailableException $refusal) {
            return $this->kept($account, new ConnectionTestResult(ok: false, message: $refusal->getMessage()), null);
        }
        if (!$answer->ok()) {
            return $this->kept($account, new ConnectionTestResult(ok: false, message: (string) $answer->message, httpStatus: $answer->status), $answer->code);
        }

        $this->abilities->forgetRefusals($account->id);
        $account->refresh()->forceFill(['package_name' => mb_substr((string) $answer->text('packageName'), 0, 60) ?: null]);

        return $this->kept($account, new ConnectionTestResult(ok: true, message: translate('oto_account_answers'), httpStatus: $answer->status), null);
    }

    private function kept(OtoAccount $account, ConnectionTestResult $result, ?string $code): ConnectionTestResult
    {
        $account->forceFill([
            'checked_at' => now(),
            'last_error_code' => $result->ok ? null : $code,
            'last_error_message' => $result->ok ? null : mb_substr($result->message, 0, 255),
        ])->save();

        return $result;
    }
}
