<?php

namespace App\Services\Privacy;

use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\DeliveryMan;
use App\Models\Product;
use App\Services\Marketplace\SellerPrincipal;
use App\Utils\Helpers;
use App\Utils\RequestArea;
use Closure;

/**
 * Who reads the answer that is being written: the staff on their panel, one shop on its own panel or its own app, one rider in the riders' app, or
 * anybody. The models that hold fields of their owner ask it while they are turned into an array.
 *
 * Whoever is not recognised is a stranger, so a road nobody thought of tells too little and never too much. A path alone recognises nobody: the
 * seller APIs serve other shops' products and the riders too.
 */
class ReaderOfTheAnswer
{
    private const STAFF_PANEL = 'admin';

    private const SHOP_OF_THE_CALLER = 'reader_of_the_answer.shop_of_the_caller';

    private const PRODUCTS_OF_THE_SHOP = 'reader_of_the_answer.products_of_the_shop';

    private static int $recordsBeingWritten = 0;

    /**
     * Runs a write that keeps the whole row, whoever asks for it: the copy of a product an order line keeps is written while the customer pays, and
     * the profit of the sale is worked out from the cost in it.
     */
    public static function writingARecord(Closure $write): mixed
    {
        self::$recordsBeingWritten++;

        try {
            return $write();
        } finally {
            self::$recordsBeingWritten--;
        }
    }

    public function readsEverything(): bool
    {
        return self::$recordsBeingWritten > 0
            || (request()->segment(1) === self::STAFF_PANEL && auth('admin')->check());
    }

    public function isTheShop(int|string|null $sellerId): bool
    {
        return $sellerId !== null && $this->sellerId() === (int) $sellerId;
    }

    /** For a row that knows its product and not its shop. Only a shop is asked about, and a product once a request. */
    public function isTheShopOfTheProduct(int|string|null $productId): bool
    {
        $sellerId = $this->sellerId();

        if ($sellerId === null || $productId === null) {
            return false;
        }

        $answers = request()->attributes->get(self::PRODUCTS_OF_THE_SHOP, []);
        $answers[$productId] ??= Product::withoutGlobalScopes()->ofSeller(sellerId: $sellerId)->whereKey($productId)->exists();
        request()->attributes->set(self::PRODUCTS_OF_THE_SHOP, $answers);

        return $answers[$productId];
    }

    public function isTheRider(int|string|null $riderId): bool
    {
        return $riderId !== null && $this->rider()?->id === (int) $riderId;
    }

    public function isARider(): bool
    {
        return $this->rider() !== null;
    }

    /** What {@see \App\Http\Middleware\DeliveryManAuth} put there; what a caller sends under the name is a text or a list. */
    private function rider(): ?DeliveryMan
    {
        $rider = request()->input('delivery_man');

        return $rider instanceof DeliveryMan ? $rider : null;
    }

    private function sellerId(): ?int
    {
        if (!RequestArea::isPanel()) {
            return null;
        }

        $id = RequestArea::isApi() ? $this->sellerOfTheApi() : auth('seller')->id();

        return $id === null ? null : (int) $id;
    }

    /** The v3 routes have the shop their middleware found; the v2 handlers each look the token up themselves, so it is looked up here once a request. */
    private function sellerOfTheApi(): ?int
    {
        $request = request();
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);

        if ($principal instanceof SellerPrincipal) {
            return $principal->seller->id;
        }

        if (!$request->attributes->has(self::SHOP_OF_THE_CALLER)) {
            $request->attributes->set(self::SHOP_OF_THE_CALLER, Helpers::getSellerByToken($request)?->id);
        }

        return $request->attributes->get(self::SHOP_OF_THE_CALLER);
    }
}
