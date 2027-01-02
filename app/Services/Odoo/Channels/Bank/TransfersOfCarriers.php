<?php

namespace App\Services\Odoo\Channels\Bank;

use App\Models\CarrierCashMovement;
use App\Models\ChannelBankLine;
use App\Models\ChannelBankUse;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What shipping companies paid over, at the lines of the bank. The companies' own statements say what was paid and stay where they are; here stands which line of
 * the bank it was, and the book of the company reads that from here.
 */
final class TransfersOfCarriers
{
    private const AT_A_TIME = 500;

    public function __construct(
        private readonly BankBook $book,
        private readonly CashPaidOver $cash,
        private readonly CarrierDesks $desks,
        private readonly LegalEntityRegistry $companies,
    ) {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('carrier_cash_movements') && Schema::hasColumn('channel_bank_uses', 'carrier_cash_movement_id');
    }

    /**
     * Says that a line of the bank is this transfer, all of it or a part.
     *
     * @throws NotTaken
     */
    public function arrived(ChannelBankLine $line, int $transfer, ?string $amount, ?string $bankFee, ?int $by): ChannelBankUse
    {
        return DB::transaction(function () use ($line, $transfer, $amount, $bankFee, $by): ChannelBankUse {
            $line = ChannelBankLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $transfer = CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->whereKey($transfer)->lockForUpdate()->firstOrFail();
            if (!$this->belongsToTheAccountOf($line, $transfer)) {
                throw new NotTaken(translate('this_bank_account_belongs_to_another_company'));
            }
            if ($transfer->currency !== null && $transfer->currency !== $line->currency) {
                throw new NotTaken(translate('the_bank_shows_this_transfer_in_another_currency'));
            }
            $left = $this->book->leftOf($line);
            $came = Money::of($amount ?? $left);
            if (!$came->isPositive() || $came->compareTo($left) > 0) {
                throw new NotTaken(translate('this_line_has_not_that_much_left'));
            }
            $fee = $bankFee === null ? $this->book->chargeLeftOf($line) : Money::of($bankFee)->abs();
            $settled = $came->plus($fee);
            if ($settled->compareTo($this->openOf($transfer)) > 0) {
                throw new NotTaken(translate('the_payout_is_not_open_for_that_much'));
            }
            $use = ChannelBankUse::create([
                'bank_line_id' => $line->id, 'carrier_cash_movement_id' => $transfer->id, 'amount' => $came->toStorage(), 'settled' => $settled->toStorage(), 'settled_currency' => $line->currency,
                'bank_fee' => $fee->toStorage(), 'admin_id' => $by,
            ]);
            $this->cash->readFromTheBank($transfer->id);

            return $use;
        });
    }

    /**
     * The transfers a line may be, those it names first. One that only has the same amount is offered and never tied by itself.
     *
     * @return Collection<int, array{transfer: CarrierCashMovement, open: Money, is_named: bool}>
     */
    public function mayBe(ChannelBankLine $line): Collection
    {
        if (!self::isReady()) {
            return collect();
        }
        $words = mb_strtolower($line->reference . ' ' . $line->description);
        $left = $this->book->leftOf($line);

        return CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->where(static fn ($same) => $same->whereNull('currency')->orWhere('currency', $line->currency))
            ->latest('happened_at')->latest('id')->limit(self::AT_A_TIME)->get()
            ->map(fn (CarrierCashMovement $transfer): array => ['transfer' => $transfer, 'open' => $this->openOf($transfer), 'is_named' => preg_match('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($transfer->nameOfIt()), '/') . '(?![\p{L}\p{N}])/u', $words) === 1])
            ->filter(fn (array $one): bool => $one['open']->isPositive() && ($one['is_named'] || $one['open']->equals($left)) && $this->belongsToTheAccountOf($line, $one['transfer']))
            ->sortByDesc('is_named')->values();
    }

    private function openOf(CarrierCashMovement $transfer): Money
    {
        return Money::of($transfer->amount)->minus(Money::sum($transfer->bankUses()->standing()->pluck('settled')));
    }

    private function belongsToTheAccountOf(ChannelBankLine $line, CarrierCashMovement $transfer): bool
    {
        $market = $this->desks->marketOf($transfer->provider, $transfer->account_key);

        return $market !== null && $line->account->storefront_country === $market && $line->account->legal_entity_id === $this->companies->forCountry($market)?->id;
    }
}
