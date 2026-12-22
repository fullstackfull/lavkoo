<?php

namespace App\Services\Fulfillment;

use App\Services\Fulfillment\Data\AssignmentResult;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\ProductCountry;
use Illuminate\Http\Request;

/**
 * Turns the product form's "Fulfillment provider" field into an assignment.
 *
 * The field is optional: a form that was not shown it (vendor product, gallery clone, an admin without the
 * third-party permission, a database where the migration has not run) does not send it, and nothing
 * happens. The assignment service stays the only thing that changes a product's provider, and it refuses
 * what is unsafe; this class only decides whether the form had a say.
 *
 * The form is a catalogue screen and the field needs another permission, so it is asked for the country the
 * product is sold from (g:254): a role that holds it in one country has no say about another's product.
 */
class ProductFormProviderSelection
{
    public const FIELD = 'fulfillment_provider';

    public const PERMISSION = '3rd_party_setup';

    public function __construct(
        private readonly ProductProviderAssignmentService $assignments,
        private readonly StaffModuleAccess $access,
    ) {
    }

    /** Whether the signed-in admin may choose who delivers the products of a country; for a product that is not saved yet, in every country they hold. */
    public function mayChoose(?string $country): bool
    {
        return $this->access->inCountry(admin: auth('admin')->user(), country: $country, permissions: [self::PERMISSION]);
    }

    /** The outcome, or null when this submission carried no choice that this admin may make. */
    public function apply(Request $request, int $productId): ?AssignmentResult
    {
        if (!$request->has(self::FIELD) || !FulfillmentSchema::productColumnReady() || !$this->mayChoose(country: ProductCountry::ofProduct(productId: $productId))) {
            return null;
        }

        return $this->assignments->assign(
            productId: $productId,
            provider: (string) $request->input(self::FIELD),
            actorType: 'admin',
            actorId: auth('admin')->id(),
            reason: 'product_form',
        );
    }
}
