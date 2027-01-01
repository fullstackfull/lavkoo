<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelBankAccount;
use App\Models\ChannelStatementSource;
use App\Models\LegalEntity;
use App\Models\SalesChannelAccount;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/** Who sends the shop statements. Every account, country, company and currency is a source of its own, so nothing of one is ever laid beside another's. */
final class SourcesOfStatements
{
    public function __construct(private readonly LegalEntityRegistry $companies, private readonly StatementTemplates $templates)
    {
    }

    /** @return Collection<int, ChannelStatementSource> */
    public function all(): Collection
    {
        return ChannelStatementSource::query()->with(['account', 'bankAccount'])->orderByDesc('is_active')->orderBy('name')->get();
    }

    /**
     * @param array{name: string, template: string, provider?: ?string, account_id?: ?int, storefront_country?: ?string, legal_entity_id?: ?int, currency: string, bank_account_id?: ?int, days_to_arrive?: ?int, costs_are_written?: ?string} $told
     *     `legal_entity_id` is for a gateway alone: who holds a merchant account may not be the company of the market, and one account may serve several.
     * @throws NotTaken
     */
    public function open(array $told, ?int $by): ChannelStatementSource
    {
        $template = $this->templates->of($told['template']);
        $account = ($told['account_id'] ?? null) === null ? null : SalesChannelAccount::query()->findOrFail($told['account_id']);
        if ($account !== null && ($template->kind !== SourceKind::Marketplace || ($template->provider !== null && $template->provider !== $account->channel))) {
            throw new NotTaken(translate('this_kind_of_statement_is_not_of_that_account'));
        }

        $country = (string) ($account?->storefront_country ?: ($told['storefront_country'] ?? ''));
        $currency = CurrencyCode::canonical($told['currency']) ?? throw new NotTaken(translate('write_the_currency_with_three_letters'));
        $provider = mb_strtolower(trim((string) ($account?->channel ?? $template->provider ?? $told['provider'] ?? $told['name'])));
        $company = $this->holderOf(id: $told['legal_entity_id'] ?? null, kind: $template->kind) ?? $account?->legal_entity_id ?? ($country === '' ? null : $this->companies->forCountry($country)?->id);
        $this->bankAccountOf(id: $told['bank_account_id'] ?? null, company: $company);

        try {
            return ChannelStatementSource::create([
                'kind' => $template->kind->value, 'provider' => mb_substr($provider, 0, 64), 'name' => $told['name'], 'account_id' => $account?->id,
                'legal_entity_id' => $company, 'storefront_country' => $country, 'currency' => $currency, 'bank_account_id' => $told['bank_account_id'] ?? null,
                'template' => $template->key, 'costs_are_written' => $told['costs_are_written'] ?? null, 'days_to_arrive' => $told['days_to_arrive'] ?? null, 'admin_id' => $by,
                'identity' => hash('sha256', implode('|', [$template->kind->value, $provider, $account?->id, $company, $country, $currency, $account === null ? mb_strtolower(trim($told['name'])) : ''])),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new NotTaken(translate('this_source_is_here_already'));
        }
    }

    /**
     * @param array{names?: array<string, ?string>, costs_are_written?: ?string, bank_account_id?: ?int, days_to_arrive?: ?int} $told
     * @throws NotTaken
     */
    public function change(ChannelStatementSource $source, array $told): void
    {
        if (array_key_exists('bank_account_id', $told)) {
            $this->bankAccountOf(id: $told['bank_account_id'], company: $source->legal_entity_id);
            $source->bank_account_id = $told['bank_account_id'];
        }
        if (array_key_exists('names', $told)) {
            $source->names_of_columns = array_filter($told['names'], static fn (?string $name): bool => trim((string) $name) !== '');
        }
        $source->fill(array_intersect_key($told, array_flip(['costs_are_written', 'days_to_arrive'])))->save();
    }

    /** @throws NotTaken where a company is named for a source that has one already */
    private function holderOf(?int $id, SourceKind $kind): ?int
    {
        if ($id !== null && $kind !== SourceKind::Gateway) {
            throw new NotTaken(translate('the_company_of_this_source_is_that_of_its_account_or_country'));
        }

        return $id === null ? null : LegalEntity::query()->findOrFail($id)->id;
    }

    /** @throws NotTaken where the account is another company's */
    private function bankAccountOf(?int $id, ?int $company): void
    {
        if ($id !== null && ChannelBankAccount::query()->findOrFail($id)->legal_entity_id !== $company) {
            throw new NotTaken(translate('this_bank_account_belongs_to_another_company'));
        }
    }
}
