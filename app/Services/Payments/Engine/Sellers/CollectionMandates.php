<?php

namespace App\Services\Payments\Engine\Sellers;

use App\Models\PaymentCollectionMandate;
use App\Services\Payments\Engine\EngineTables;
use DateTimeInterface;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who may collect for whom (docs/payments/PROGRAM.md, rule 3). A shared owner is no mandate, and neither is one the provider has not allowed. */
#[Singleton]
final class CollectionMandates
{
    private const TABLE = 'payment_collection_mandates';

    public function __construct(private readonly EngineTables $tables)
    {
    }

    /** @return Collection<int, int> the accounts that may collect for this company in this market */
    public function accountsThatCollectFor(int $companyId, string $market, DateTimeInterface $at): Collection
    {
        if (!$this->tables->has(self::TABLE)) {
            return collect();
        }

        return PaymentCollectionMandate::query()->where(['selling_company_id' => $companyId, 'market' => strtoupper($market)])->thatCollectAt($at)
            ->pluck('account_id')->map(intval(...));
    }

    public function write(
        int $accountId,
        int $sellingCompanyId,
        string $market,
        DateTimeInterface $from,
        ?DateTimeInterface $until,
        string $document,
        ?string $providerConfirmation,
        ?int $by,
        ?string $note = null,
    ): PaymentCollectionMandate {
        Paper::mustBeWhole(document: $document, from: $from, until: $until);

        return PaymentCollectionMandate::query()->create([
            'account_id' => $accountId, 'selling_company_id' => $sellingCompanyId, 'market' => strtoupper($market), 'starts_at' => $from, 'ends_at' => $until,
            'document_reference' => trim($document), 'provider_confirmation' => $providerConfirmation, 'note' => $note, 'written_by' => $by,
        ]);
    }

    /**
     * @param bool $isTheOnlyOne nobody else holds the right, so the writer approves it alone
     * @throws DomainException where the writer approves it, where it was decided already, or where nothing says that the provider allows it
     */
    public function approve(PaymentCollectionMandate $mandate, int $by, bool $isTheOnlyOne = false): void
    {
        DB::transaction(static function () use ($mandate, $by, $isTheOnlyOne): void {
            $held = PaymentCollectionMandate::query()->lockForUpdate()->findOrFail($mandate->id);
            Paper::mustWaitFor(paper: $held, by: $by, isTheOnlyOne: $isTheOnlyOne);
            if (trim((string) $held->provider_confirmation) === '') {
                throw new DomainException('the_provider_has_not_allowed_it');
            }
            $held->forceFill(['approved_by' => $by, 'approved_at' => now()])->save();
        });
        $mandate->refresh();
    }

    public function revoke(PaymentCollectionMandate $mandate, int $by): void
    {
        $mandate->forceFill(['revoked_by' => $by, 'revoked_at' => now()])->save();
    }
}
