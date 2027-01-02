<?php

namespace App\Services\Catalog;

use App\Mail\LowShelvesMail;
use App\Models\BusinessSetting;
use App\Models\LowShelf;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;
use App\Services\Marketplace\BatchService;
use App\Services\Marketplace\Buying\BuyingDesk;
use App\Services\Marketplace\Buying\BuyingRule;

/**
 * The goods of the house that are running low, kept as they get there, and the letters about them.
 *
 * Which letters go out is chosen in the product settings and is none until somebody chooses: one within minutes, for whatever ran low since the last, one in the
 * morning with everything that is low, or both.
 */
final class LowShelves
{
    public const SETTING = 'low_stock_letters';

    public const ADDRESS = 'low_stock_letters_to';

    public const NONE = 'none';

    public const AT_ONCE = 'at_once';

    public const DAILY = 'daily';

    public const BOTH = 'both';

    public const ALL = [self::NONE, self::AT_ONCE, self::DAILY, self::BOTH];

    private const LAST_MORNING = 'low_stock_letter_of_the_morning';

    private const HOUR_OF_THE_MORNING = 8;

    /** What one letter shows; the list of the panel has the rest. */
    private const SHOWN = 30;

    public static function letters(): string
    {
        $chosen = getWebConfig(name: self::SETTING);

        return in_array($chosen, self::ALL, true) ? $chosen : self::NONE;
    }

    public static function address(): ?string
    {
        foreach ([getWebConfig(name: self::ADDRESS), getWebConfig(name: 'company_email')] as $address) {
            if (is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                return $address;
            }
        }

        return null;
    }

    /** Asked after every move of a shelf, so the database is asked once. */
    private static function areKept(): bool
    {
        return once(static fn (): bool => Schema::hasTable('low_shelves'));
    }

    /** Keeps the product while it is low and forgets it once there is enough again. */
    public function look(Product $product): void
    {
        if ($product->added_by !== 'admin' || !self::areKept()) {
            return;
        }

        if ($product->status !== 1 || $product->current_stock > ProductShelf::limitOf(product: $product)) {
            LowShelf::where('product_id', $product->id)->delete();

            return;
        }

        LowShelf::updateOrCreate(['product_id' => $product->id], ['left' => (int) $product->current_stock]);
    }

    /** For the task of every minute. */
    public function sendWhatIsDue(): void
    {
        $letters = self::letters();
        $address = $letters === self::NONE ? null : self::address();
        if ($address === null || !self::areKept()) {
            return;
        }

        try {
            if ($letters !== self::AT_ONCE && $this->isTheMorningLetterDue()) {
                BusinessSetting::updateOrCreate(['type' => self::LAST_MORNING], ['value' => now()->toDateString()]);
                $this->write(to: $address, shelves: $this->everything(), isTheMorning: true);
            } elseif ($letters !== self::DAILY) {
                $this->write(to: $address, shelves: $this->low()->whereNull('told_at'), isTheMorning: false);
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    private function isTheMorningLetterDue(): bool
    {
        return now()->hour >= self::HOUR_OF_THE_MORNING
            && BusinessSetting::where('type', self::LAST_MORNING)->value('value') !== now()->toDateString();
    }

    /** Everything that is low now, those too that were low before anybody kept them. */
    private function everything(): Builder
    {
        ProductShelf::lowOrGone(products: Product::withoutGlobalScopes()->where('added_by', 'admin'))
            ->whereNotIn('id', LowShelf::query()->select('product_id'))
            ->chunkById(500, function (Collection $products): void {
                $products->each(fn (Product $product) => $this->look(product: $product));
            });

        return $this->low();
    }

    private function low(): Builder
    {
        return LowShelf::query()->whereHas('product', static fn (Builder $product): Builder => $product->withoutGlobalScopes()->where('status', 1));
    }

    /** What is shown is marked as told before the letter leaves, so that a mail host that is down does not get the same letter every minute. */
    private function write(string $to, Builder $shelves, bool $isTheMorning): void
    {
        $count = $shelves->count();
        $expiring = $isTheMorning ? app(BatchService::class)->expiringSoon()->whereNull('seller_id')->count() : 0;
        if ($count === 0 && $expiring === 0) {
            return;
        }

        $shown = $shelves->clone()->with(['product' => static fn ($product) => $product->withoutGlobalScopes()])->orderBy('left')->orderBy('id')->limit(self::SHOWN)->get();
        $shelves->clone()->update(['told_at' => now()]);
        $toOrder = $isTheMorning && app(BuyingRule::class)->isOn() ? app(BuyingDesk::class)->howMany() : 0;
        Mail::to($to)->send(new LowShelvesMail(shelves: $shown, count: $count, isTheMorning: $isTheMorning, expiring: $expiring, toOrder: $toOrder));
    }
}
