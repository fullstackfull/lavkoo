<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Models\AuditLog;
use App\Models\CarrierAccountOperation;
use App\Models\CarrierAccountRoad;
use App\Models\CarrierAccountRole;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/** Who changed what of an account, and when, out of the book every change is written in. A key is told by its name and never by what it was. */
final class HistoryOfAnAccount
{
    private const NEWEST = 15;

    private const WRITTEN_APART = [CarrierAccountRole::class, CarrierAccountOperation::class, CarrierAccountRoad::class];

    private const FACTS = [
        'name' => 'name_of_the_account', 'storefront_country' => 'shop_of_the_account', 'legal_entity_id' => 'company_of_ours_in_the_contract', 'merchant_number' => 'number_of_ours_at_the_company',
        'contract_number' => 'contract_number', 'contract_version' => 'version_of_the_contract', 'contract_from' => 'from_day', 'contract_until' => 'until_day', 'plan' => 'plan_of_the_account',
        'catalogue_currency' => 'catalogue_currency', 'parcel_currency' => 'parcel_currency', 'cash_currency' => 'cash_currency', 'settlement_currency' => 'settlement_currency', 'enabled' => 'whether_the_account_is_on', 'settings' => 'what_it_needs_from_us',
    ];

    /** @return list<array{what: string, more: string, who: string, when: string}> the newest first */
    public static function of(AccountOfACompany $account): array
    {
        if (!Schema::hasTable('audit_logs')) {
            return [];
        }

        return AuditLog::query()
            ->where(static function (Builder $any) use ($account): void {
                $any->where(static fn (Builder $card): Builder => $card->where('subject_type', 'carrier_account')->where('subject_id', $account->id));
                foreach (self::WRITTEN_APART as $model) {
                    $rows = $model::query()->where('provider', $account->provider)->where('account_id', $account->id)->pluck('id');
                    $any->orWhere(static fn (Builder $row): Builder => $row->where('subject_type', (new $model)->getTable())->whereIn('subject_id', $rows));
                }
            })
            ->latest('id')->limit(self::NEWEST)->get()
            ->map(static fn (AuditLog $line): array => [
                'what' => translate(self::word($line)), 'more' => self::more($line), 'who' => (string) $line->actor_name, 'when' => dateForItsReaders(date: $line->created_at, format: 'j F Y, H:i'),
            ])->all();
    }

    private static function word(AuditLog $line): string
    {
        $isYes = static fn (string $key): bool => (bool) ($line->after[$key] ?? false);

        return match ($line->action) {
            'integration.carrier_account_opened' => 'the_account_was_opened',
            'integration.carrier_account_changed' => 'the_account_was_changed',
            'integration.carrier_contract_proved' => 'the_contract_was_proved',
            'integration.carrier_account_stopped' => 'new_bookings_were_stopped',
            'integration.carrier_account_goes_on' => 'new_bookings_go_on',
            'integration.carrier_role_chosen' => $isYes('is_chosen') ? 'a_role_was_given' : 'a_role_was_taken_back',
            'integration.carrier_role_proved' => 'a_role_was_proved',
            'integration.carrier_operation_set' => 'an_operation_was_set',
            'integration.carrier_road_written' => 'a_road_was_written_down',
            'integration.carrier_road_chosen' => $isYes('is_chosen') ? 'a_road_was_opened' : 'a_road_was_closed',
            'integration.carrier_cash_chosen' => $isYes('cash_is_chosen') ? 'cash_was_opened_on_a_road' : 'cash_was_closed_on_a_road',
            default => 'the_account_was_changed',
        };
    }

    private static function more(AuditLog $line): string
    {
        $after = $line->after ?? [];

        return match (true) {
            isset($after['from_country'], $after['to_country']) => NameOfACountry::of($after['from_country']) . ' / ' . NameOfACountry::of($after['to_country']),
            isset($after['role']) => translate(CarrierRole::from($after['role'])->labelKey()),
            isset($after['operation'], $after['mode']) => translate(CarrierOperation::from($after['operation'])->labelKey()) . ': ' . translate(OperationMode::from($after['mode'])->labelKey()),
            isset($after['stopped_because']) => $after['stopped_because'],
            $line->action === 'integration.carrier_account_changed' => sideBySide(self::changed($line)),
            default => '',
        };
    }

    /** @return list<string> */
    private static function changed(AuditLog $line): array
    {
        $facts = array_filter(self::FACTS, static fn (string $fact): bool => ($line->before[$fact] ?? null) !== ($line->after[$fact] ?? null), ARRAY_FILTER_USE_KEY);
        $keys = ($line->context['secrets_changed'] ?? []) === [] ? [] : ['keys_of_the_account'];

        return array_map(translate(...), [...array_values($facts), ...$keys]);
    }
}
