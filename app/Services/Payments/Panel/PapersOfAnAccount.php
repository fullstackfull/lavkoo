<?php

namespace App\Services\Payments\Panel;

use App\Models\PaymentCollectionMandate;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\SettingsContent;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * The papers that let an account of one company take the payments of another. One person writes a paper down and another one approves it; until then, and
 * from the moment it is taken back, the account takes nothing in that market. Where nobody else may approve it, as in a shop with one administrator, the one
 * who wrote it does (the owner, 1 January 2027), and the audit says so.
 */
final class PapersOfAnAccount
{
    public function __construct(
        private readonly CollectionMandates $mandates,
        private readonly EngineTables $tables,
        private readonly AccountsInSight $sight,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * What stands between an account and the markets it serves for another company than its own.
     *
     * @param array<int, AccountCard> $accounts
     * @param array<string, MarketCard> $markets
     * @return list<array{account: AccountCard, market: MarketCard, papers: list<PaymentCollectionMandate>}>
     */
    public function neededBy(array $accounts, array $markets, SettingsContent $content): array
    {
        $needed = [];
        foreach ($this->tables->has('payment_collection_mandates') ? $accounts : [] as $account) {
            foreach (array_intersect_key($markets, array_flip($content->marketsOf(account: $account->id))) as $market) {
                if ($market->companyId !== null && $account->companyId !== $market->companyId) {
                    $needed[] = ['account' => $account, 'market' => $market, 'papers' => $this->of(account: $account, market: $market)];
                }
            }
        }

        return $needed;
    }

    /** @throws DomainException */
    public function write(AccountCard $account, MarketCard $market, string $document, ?string $providerSaid, string $from, ?string $until, int $adminId): void
    {
        $paper = $this->mandates->write(
            accountId: $account->id,
            sellingCompanyId: $market->companyId,
            market: $market->key,
            from: CarbonImmutable::parse($from)->startOfDay(),
            until: $until === null ? null : CarbonImmutable::parse($until)->endOfDay(),
            document: $document,
            providerConfirmation: $providerSaid,
            by: $adminId,
        );
        $this->record(action: 'payments.collection_paper_written', paper: $paper);
    }

    /** @throws DomainException */
    public function approve(PaymentCollectionMandate $paper, AccountCard $account, SettingsContent $content, int $adminId): void
    {
        $this->mandates->approve(mandate: $paper, by: $adminId, isTheOnlyOne: $this->isTheOnlyOne(paper: $paper, account: $account, content: $content, adminId: $adminId));
        $this->record(action: 'payments.collection_paper_approved', paper: $paper, more: AnotherPerson::inTheAudit(writtenBy: $paper->written_by, approvedBy: $adminId));
    }

    /** Another person than the one who wrote it, or that one where there is no other. */
    public function mayApprove(PaymentCollectionMandate $paper, AccountCard $account, SettingsContent $content, int $adminId): bool
    {
        return AnotherPerson::mayApprove(
            writtenBy: $paper->written_by,
            approvedBy: $adminId,
            isTheOnlyOne: $this->isTheOnlyOne(paper: $paper, account: $account, content: $content, adminId: $adminId),
        );
    }

    private function isTheOnlyOne(PaymentCollectionMandate $paper, AccountCard $account, SettingsContent $content, int $adminId): bool
    {
        return $paper->written_by === $adminId && !PaymentPanelPermissionService::somebodyElseCanIn(
            adminId: $adminId,
            permission: PaymentPanelPermissionService::APPROVE_LINKS,
            markets: $this->marketsToAnswerFor(account: $account, market: $paper->market, content: $content),
        );
    }

    public function revoke(PaymentCollectionMandate $paper, int $adminId): void
    {
        if ($paper->revoked_at === null) {
            $this->mandates->revoke(mandate: $paper, by: $adminId);
            $this->record(action: 'payments.collection_paper_taken_back', paper: $paper);
        }
    }

    /** It is a word about the account and about the market, so whoever decides it answers for both. */
    public function mayDecide(AccountCard $account, string $market, SettingsContent $content): bool
    {
        return PaymentPanelPermissionService::canIn(
            permission: PaymentPanelPermissionService::APPROVE_LINKS,
            markets: $this->marketsToAnswerFor(account: $account, market: $market, content: $content),
        );
    }

    /** @return list<string> */
    private function marketsToAnswerFor(AccountCard $account, string $market, SettingsContent $content): array
    {
        return array_values(array_unique([...$this->sight->feltIn(account: $account, content: $content), $market]));
    }

    /** @return list<PaymentCollectionMandate> the newest first, those that were taken back left out */
    private function of(AccountCard $account, MarketCard $market): array
    {
        return PaymentCollectionMandate::query()
            ->where(['account_id' => $account->id, 'selling_company_id' => $market->companyId, 'market' => $market->key])
            ->whereNull('revoked_at')->orderByDesc('id')->get()->all();
    }

    /** @param array<string, mixed> $more */
    private function record(string $action, PaymentCollectionMandate $paper, array $more = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'payment_collection_mandate', 'id' => $paper->id],
            after: ['account' => $paper->account_id, 'company' => $paper->selling_company_id, 'document' => $paper->document_reference, 'from' => $paper->starts_at?->toDateString(), 'until' => $paper->ends_at?->toDateString(), ...$more],
            country: $paper->market,
        );
    }
}
