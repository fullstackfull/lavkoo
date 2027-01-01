<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderHttp;
use App\Services\Fulfillment\Support\SoapBody;

/**
 * The one door to Aramex: SOAP 1.1 over HTTPS, as the contracts at ws.aramex.net/ShippingAPI.V2 describe it (read 2027-01-01). Every call names the
 * account it is made on and the operation it is, waits for that account's switch, and is asked once.
 */
class AramexClient
{
    public const NAMESPACE = 'http://ws.aramex.net/ShippingAPI/v1/';

    /** Lists of plain words are typed in a namespace of their own in the contract. */
    private const WORDS = ['string' => 'http://schemas.microsoft.com/2003/10/Serialization/Arrays'];

    public function __construct(private readonly ProviderHttp $http)
    {
    }

    /**
     * @param array<string, mixed> $with the fields after `ClientInfo` and `Transaction`, in the order of the contract
     * @param string $reference our own reference of what is asked about
     * @throws ProviderUnavailableException where the switch is shut or the account is not complete: nothing was sent
     */
    public function ask(AramexAccount $account, AramexOperation $operation, array $with = [], string $reference = '', ?int $fulfillmentId = null): AramexAnswer
    {
        $isOpen = collect($operation->switches())->contains(static fn (AramexSwitch $switch): bool => $account->isOpen($switch));
        if (!$isOpen) {
            throw new ProviderUnavailableException(translate('direct_this_ability_is_closed'));
        }
        $missing = $account->missing();
        if ($missing !== []) {
            throw new ProviderUnavailableException(translate('direct_account_is_not_complete') . ' (' . implode(', ', $missing) . ')');
        }

        [$service, $name, $request] = $operation->inTheContract();
        $fields = [
            'ClientInfo' => $account->signature(),
            'Transaction' => ['Reference1' => $reference, 'Reference2' => null, 'Reference3' => null, 'Reference4' => null, 'Reference5' => null],
        ] + $with;

        return AramexAnswer::of($this->http->send(
            provider: AramexAccount::identity(),
            operation: $operation->value,
            method: 'POST',
            url: "{$account->address()}/{$service}/Service_1_0.svc",
            headers: ['SOAPAction' => '"' . self::NAMESPACE . 'Service_1_0/' . $name . '"'],
            json: SoapBody::forLog($fields),
            fulfillmentId: $fulfillmentId,
            accountId: $account->config->idOfACountrysOwnAccount(),
            soap: SoapBody::write(request: $request, namespace: self::NAMESPACE, fields: $fields, foreign: self::WORDS),
        ));
    }
}
