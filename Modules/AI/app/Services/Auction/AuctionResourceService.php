<?php

namespace Modules\AI\app\Services\Auction;

use Modules\AI\app\Exceptions\ApiException;
use Modules\AI\app\Services\ProductResourceService;
use Modules\TaxModule\app\Traits\VatTaxManagement;

class AuctionResourceService
{
    use VatTaxManagement;

    /** The add-on's name as `modules_statuses.json` and `Modules/{name}/Addon/info.php` spell it. */
    private const THE_AUCTION_ADDON = 'Auction';

    private const WITHOUT_THE_ADDON = 'The auction add-on is not installed on this storefront, so an auction prompt cannot be built';

    public function __construct(
        private readonly ProductResourceService $productResourceService = new ProductResourceService()
    ) {
    }

    /**
     * What an auction prompt may offer, which includes the item conditions the auction add-on declares.
     *
     * `Modules\Auction` is a separate install: it is in no checkout of this repository, and `modules_statuses.json` enables it for the
     * installations that have dropped it in. Every other place in this application that reaches the add-on's code asks whether it is
     * published first -- eighty references across the thirteen other files that hold one, from the admin dashboard to the storefront's home
     * page -- and this was the one that did not. `getCheckAddonPublishedStatus()` answers 0 unless `Modules/Auction/Addon/info.php` is on disk AND says
     * published, so it is the same question as "can this class be loaded"; without the ask, `ItemCondition` below is a PHP `Error`, and
     * `catch (Exception $e)` in all three of the controllers that reach here does not catch an `Error`: the seller app, the customer app
     * and the vendor panel each answered a 500 where the add-on is not installed. The code on the exception is what those controllers
     * turn into the status, so a caller is told 404 -- there is nothing behind this helper on this installation -- rather than a fault.
     *
     * @throws ApiException where the auction add-on is not installed.
     */
    public function generalSetupData(): array
    {
        if (!getCheckAddonPublishedStatus(moduleName: self::THE_AUCTION_ADDON)) {
            throw new ApiException(self::WITHOUT_THE_ADDON, 404);
        }

        $productResources = $this->productResourceService->productGeneralSetupData();

        return [
            'categories' => $productResources['categories'],
            'brands' => $productResources['brands'],
            'product_types' => ['physical'],
            'item_conditions' => \Modules\Auction\app\Enums\ItemCondition::ALL,
        ];
    }

    public function taxOptions(): array
    {
        $taxData = $this->getTaxSystemType();
        $taxVats = $taxData['taxVats'];

        if (is_array($taxVats)) {
            $taxVats = collect($taxVats);
        }

        return $taxVats
            ->mapWithKeys(function ($tax) {
                $name = strtolower((string) ($tax->name ?? $tax['name'] ?? ''));
                $id = (int) ($tax->id ?? $tax['id'] ?? 0);

                return $name !== '' && $id > 0 ? [$name => $id] : [];
            })
            ->toArray();
    }
}
