<?php

namespace App\Services\Payments;

use App\Models\OfflinePaymentMethod;
use App\Services\Identity\PlainRowId;
use Illuminate\Database\Eloquent\Builder;

/**
 * The offline payment method a request names, if it is one the platform offers customers, and the details that may be recorded with it.
 *
 * An offline payment is a CLAIM: the customer says they have paid by bank transfer or at a counter, fills in whatever the admin asked for
 * (a reference, the branch, the day) and somebody later reads that claim and marks the money received. So the record IS the payment, and a
 * claim that names no method is a claim nobody can check: the admin's screen shows the method's name and the fields the admin asked for,
 * and with none of it there is nothing on the screen to verify against the bank.
 *
 * Every list the platform shows asks one question -- `status = 1`, the admin's switch for a method -- and every writer asked it too. What no
 * writer did was ACT on the answer: four of them wrote `if (isset($method))` and carried on when the id named none, so an id a device made
 * up produced an order placed with an empty offline block, or a due payment recorded as made by `offline_payment` with no method, no
 * reference and no note, told to the customer as `payment_successful` and pushed to the seller. That is this class's reason to exist: one
 * reader, so the answer is a method or a refusal rather than a method or silence.
 *
 * What it deliberately does NOT decide:
 *
 *   - whether offline payment is offered in this market at all. That is `StorefrontPaymentMethods::assertChoiceIsNotSwitchedOff()`, which
 *     the payment steps already call, and it is about the CHANNEL rather than about one method of it;
 *   - what happens when a request names NO method. The Saudi baseline accepts an offline order that names none
 *     (`tests/Fixtures/SaudiGolden/offline_payment.json` is placed with `payment_note` and nothing else, and is accepted), so an empty id
 *     stays what it is today and only a FILLED id that names nothing is refused. Requiring a method on that path is the owner's call,
 *     because it would turn a working Saudi checkout into a refusal.
 */
final class OfferedOfflinePaymentMethod
{
    /** The one question every list of offline methods asks: the admin's switch for the method. */
    public const OFFERED_TO_CUSTOMERS = ['status' => 1];

    /** The method with this id that a customer may pay with, or null when the id names none they may. */
    public function offered(mixed $methodId): ?OfflinePaymentMethod
    {
        $id = PlainRowId::in($methodId);

        return $id === null ? null : $this->listForCustomers()->whereKey($id)->first();
    }

    /** @return Builder<OfflinePaymentMethod> */
    public function listForCustomers(): Builder
    {
        return OfflinePaymentMethod::query()->where(self::OFFERED_TO_CUSTOMERS);
    }

    /**
     * What is recorded for a payment made with this method: the method itself, and the fields the admin asked the customer for.
     *
     * The fields are taken from the METHOD rather than from the request, so a device cannot add a key of its own to a record an admin
     * reads, and a field the customer left out is left out rather than stored empty -- which is what all four writers did by hand.
     *
     * @param array<string, mixed> $values what the customer filled in, by field name
     * @param array<string, mixed> $alsoRecord what this surface records beside the method, such as the customer's note
     * @return array<string, mixed>
     */
    public function detailsFor(OfflinePaymentMethod $method, array $values, array $alsoRecord = []): array
    {
        $details = ['method_id' => $method->id, 'method_name' => $method->method_name] + $alsoRecord;

        foreach (array_column((array) $method->method_informations, 'customer_input') as $field) {
            if (array_key_exists($field, $values)) {
                $details[$field] = $values[$field];
            }
        }

        return $details;
    }
}
