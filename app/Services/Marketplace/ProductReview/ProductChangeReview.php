<?php

namespace App\Services\Marketplace\ProductReview;

use App\Exceptions\TheChangeWasNotTheOneSeenException;
use App\Models\Product;
use App\Models\ProductChange;
use App\Services\AuditLogger;
use App\Traits\FileManagerTrait;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * An approved product stays on sale as it was approved while a change of it is looked at.
 *
 * Every way a seller saves a product runs inside {@see saving()}: the form writes as it always has, and what has to be looked at is taken back out of the
 * rows before anybody else can read them and kept beside the product. The price, the stock and whatever the shop does not look at stay as they were saved.
 */
class ProductChangeReview
{
    use FileManagerTrait;

    private bool $keepsThePictures = false;

    public function __construct(
        private readonly WhatIsLookedAt $lookedAt,
        private readonly PartsOfAProduct $parts,
        private readonly TheSellerOfAProduct $seller,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isKept(): bool
    {
        return Schema::hasTable('product_changes');
    }

    /** Whether the pictures on sale must stay on the disk while a seller saves other ones. */
    public function keepsThePictures(): bool
    {
        return $this->keepsThePictures;
    }

    public function waitingFor(int $productId): ?ProductChange
    {
        return $this->isKept() ? ProductChange::query()->waiting()->where('product_id', $productId)->latest('id')->first() : null;
    }

    /** The change a form may be filled with: the one that waits, or the last word was a refusal and the seller puts it right. */
    public function openTo(int $productId, int $changeId): ?ProductChange
    {
        $latest = $this->isKept() ? ProductChange::query()->where('product_id', $productId)->latest('id')->first() : null;

        return $latest?->id === $changeId && in_array($latest->state, [ProductChange::WAITING, ProductChange::REFUSED], true) ? $latest : null;
    }

    /**
     * @param ?ProductChange $from the change what is saved starts from, as a form that shows it does; without one it starts from the product on sale
     * @param Closure(): Response $save
     */
    public function saving(int $productId, int $sellerId, string $source, ?ProductChange $from, Closure $save): Response
    {
        $isApproved = fn (): bool => Product::withoutGlobalScopes()->where(['id' => $productId, 'added_by' => 'seller', 'user_id' => $sellerId, 'request_status' => 1])->exists();
        if (!$this->isKept() || !$isApproved()) {
            return tap($save(), fn () => $this->withdraw($productId, $sellerId));
        }
        if (!$this->lookedAt->looksAtChanges() && $from === null && $this->waitingFor($productId) === null) {
            return $save();
        }

        DB::beginTransaction();
        try {
            Product::withoutGlobalScopes()->lockForUpdate()->whereKey($productId)->value('id');
            $onSale = $this->parts->read($productId);
            $waiting = $this->waitingFor($productId);
            if ($from !== null) {
                $this->parts->write($productId, $from->after, isHeard: false);
            }

            $this->keepsThePictures = in_array(PartsOfAProduct::PICTURES, [...$this->lookedAt->parts(), ...($waiting?->parts() ?? []), ...($from?->parts() ?? [])], true);
            $answer = $save();
            if (($answer->exception ?? null) !== null) {
                DB::rollBack();

                return $answer;
            }
            $this->holdBack($productId, $sellerId, $source, $onSale, $waiting, $from);
            DB::commit();
        } catch (\Throwable $failure) {
            DB::rollBack();

            throw $failure;
        } finally {
            $this->keepsThePictures = false;
        }
        cacheRemoveByType(type: 'products');

        return $answer;
    }

    /** @param array<string, array<string, mixed>> $onSale */
    private function holdBack(int $productId, int $sellerId, string $source, array $onSale, ?ProductChange $waiting, ?ProductChange $from): void
    {
        $saved = $this->parts->read($productId);
        $watched = array_unique([...$this->lookedAt->partsThatWait($onSale, $saved), ...($waiting?->parts() ?? []), ...($from?->parts() ?? [])]);
        $held = array_filter(
            array_intersect_key($saved, array_flip($watched)),
            fn (array $state, string $part): bool => !$this->parts->isTheSame($part, $onSale[$part], $state),
            ARRAY_FILTER_USE_BOTH,
        );
        $takenBack = array_intersect_key($onSale, $held + ($from?->after ?? []));
        if ($takenBack !== []) {
            $this->parts->write($productId, $takenBack, isHeard: true);
        }

        $wanted = $from !== null || $waiting === null ? $held : $held + $waiting->after;
        $before = array_intersect_key($onSale, $wanted);
        if ($wanted === []) {
            $waiting?->fill(['state' => ProductChange::WITHDRAWN, 'decided_at' => now()])->save();
        } elseif ($waiting === null) {
            ProductChange::query()->create(['product_id' => $productId, 'seller_id' => $sellerId, 'state' => ProductChange::WAITING, 'before' => $before, 'after' => $wanted, 'source' => $source, 'sent_at' => now()]);
        } elseif ($held !== [] && $wanted != $waiting->after) {
            $waiting->fill(['before' => $before, 'after' => $wanted, 'source' => $source, 'sent_at' => now()])->save();
        }
    }

    /** The seller takes back what they asked for; the product on sale is not touched. */
    public function withdraw(int $productId, int $sellerId): bool
    {
        return $this->isKept() && ProductChange::query()->waiting()->where(['product_id' => $productId, 'seller_id' => $sellerId])->update(['state' => ProductChange::WITHDRAWN, 'decided_at' => now()]) > 0;
    }

    /** What this person looked at: the change and the product it would change. */
    public function mark(ProductChange $change): string
    {
        return hash('sha256', json_encode([$change->id, $change->state, $change->after, array_intersect_key($this->parts->read($change->product_id), $change->after)]));
    }

    /** @param string $seen the mark of what this person looked at, so that nobody accepts what they never saw */
    public function accept(ProductChange $change, string $seen): void
    {
        $product = DB::transaction(function () use ($change, $seen): Product {
            $held = $this->held($change, $seen);
            $onSale = array_intersect_key($this->parts->read($held->product_id), $held->after);
            $wanted = $held->after;
            if (isset($wanted[PartsOfAProduct::PICTURES])) {
                $gone = array_diff_key(PartsOfAProduct::picturesOf($held->before[PartsOfAProduct::PICTURES]), PartsOfAProduct::picturesOf($onSale[PartsOfAProduct::PICTURES]));
                $wanted[PartsOfAProduct::PICTURES] = PartsOfAProduct::withoutPictures($wanted[PartsOfAProduct::PICTURES], $gone);
                $this->deleteAll(array_keys(array_diff_key(PartsOfAProduct::picturesOf($onSale[PartsOfAProduct::PICTURES]), PartsOfAProduct::picturesOf($wanted[PartsOfAProduct::PICTURES]))));
            }
            $this->parts->write($held->product_id, $wanted, isHeard: true);

            return $this->close($held, ProductChange::ACCEPTED, 'product.change_accepted', $onSale, $wanted);
        });

        cacheRemoveByType(type: 'products');
        $this->seller->tell($product, TheSellerOfAProduct::APPROVED);
    }

    public function refuse(ProductChange $change, string $seen, string $reason): void
    {
        $product = DB::transaction(function () use ($change, $seen, $reason): Product {
            $held = $this->held($change, $seen);
            $held->reason = $reason;

            return $this->close($held, ProductChange::REFUSED, 'product.change_refused', null, ['reason' => $reason] + $held->after);
        });

        $this->seller->tell($product, TheSellerOfAProduct::REJECTED);
    }

    private function held(ProductChange $change, string $seen): ProductChange
    {
        $held = ProductChange::query()->lockForUpdate()->findOrFail($change->id);
        if ($held->state !== ProductChange::WAITING || !hash_equals($this->mark($held), $seen)) {
            throw new TheChangeWasNotTheOneSeenException();
        }

        return $held;
    }

    private function close(ProductChange $held, string $state, string $action, ?array $before, array $after): Product
    {
        $held->fill(['state' => $state, 'decided_at' => now(), 'decided_by' => auth('admin')->id()])->save();
        $product = Product::withoutGlobalScopes()->findOrFail($held->product_id);
        $this->audit->recordOrFail(action: $action, subject: $product, before: $before, after: $after, country: $product->storefront_country ?? null);

        return $product;
    }
}
