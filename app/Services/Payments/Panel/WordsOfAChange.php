<?php

namespace App\Services\Payments\Panel;

use App\Models\Category;
use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\SettingChange;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Storefront\StorefrontChoice;

/** Says a change, a row or a refusal of the settings in words a person reads. */
final class WordsOfAChange
{
    public function __construct(private readonly MerchantAccounts $accounts)
    {
    }

    /** @return array{what: string, where: string, field: string, from: string, to: string} */
    public function of(SettingChange $change): array
    {
        return [
            'what' => $this->row(section: $change->section, key: $change->key),
            'where' => $change->markets === null ? translate('every_market') : sideBySide(array_map(StorefrontChoice::nameOf(...), $change->markets)),
            'field' => $change->field === null ? translate($change->kind === SettingChange::ADDED ? 'settings_row_added' : 'settings_row_removed') : WordsOfPaying::field($change->field),
            'from' => $this->value(field: $change->field, value: $change->from, section: $change->section),
            'to' => $this->value(field: $change->field, value: $change->to, section: $change->section),
        ];
    }

    /** The thing a row is about: an account and its market, or a gateway and where the rule holds. */
    public function row(string $section, string $key): string
    {
        $parts = array_pad(explode('|', $key, 7), 4, SettingsContent::EVERY);

        return match ($section) {
            SettingsContent::ACCOUNTS => $this->account(id: (int) $key),
            SettingsContent::ASSIGNMENTS => sideBySide([$this->account(id: (int) $parts[0]), StorefrontChoice::nameOf(country: $parts[1]), $parts[3]]),
            SettingsContent::WAYS => sideBySide([$this->account(id: (int) $parts[0]), StorefrontChoice::nameOf(country: $parts[1]), $parts[3], WordsOfPaying::wayAndProgramme(kind: $parts[4], programme: $parts[5], plan: $parts[6])]),
            SettingsContent::PLACES => sideBySide([WordsOfPaying::wayAndProgramme(kind: $parts[1], programme: $parts[2]), $parts[0] === SettingsContent::EVERY ? translate('every_market') : StorefrontChoice::nameOf(country: $parts[0])]),
            default => sideBySide([NameOfAGateway::shown(key: $parts[0]), ...$this->choice(market: $parts[1], currency: $parts[2], channel: $parts[3])]),
        };
    }

    /** @return list<string> where a rule holds, widest first */
    public function choice(string $market, string $currency, string $channel): array
    {
        return array_values(array_filter([
            $market === SettingsContent::EVERY ? translate('every_market') : StorefrontChoice::nameOf(country: $market),
            $currency === SettingsContent::EVERY ? null : $currency,
            $channel === SettingsContent::EVERY ? null : WordsOfPaying::channel($channel),
        ]));
    }

    public function account(int $id): string
    {
        $account = $this->accounts->find(id: $id);

        return match (true) {
            $account === null, !PaymentPanelPermissionService::seesAccounts() => translate('merchant_account') . ' ' . $id,
            default => sideBySide([NameOfAGateway::shown(key: $account->gateway), $account->label]),
        };
    }

    private function value(?string $field, mixed $value, string $section): string
    {
        return match (true) {
            $field === 'on' && $section === SettingsContent::OFFERS => translate($value === false ? 'hidden' : 'shown'),
            $value === null => translate('says_nothing'),
            $field === 'integration' && !PaymentPanelPermissionService::seesAccounts() => '—',
            is_bool($value) => translate($value ? 'it_is_on' : 'it_is_off'),
            $field === 'channels' => $value === [] ? translate('none') : sideBySide(array_map(static fn (string $one): string => WordsOfPaying::channel($one), $value)),
            $field === 'methods' => $value === [] ? translate('none') : sideBySide(array_map(static fn (string $one): string => WordsOfPaying::way($one), $value)),
            $field === 'countries', $field === 'products' => $value === [] ? translate('as_the_contract_says') : sideBySide($value),
            $field === 'closed' => $value === [] ? translate('none') : sideBySide(Category::query()->whereKey($value)->pluck('name')->all()),
            $field === 'environment' => translate($value === 'live' ? 'live' : 'test'),
            is_array($value) => sideBySide(array_map(
                fn (string $one): string => WordsOfPaying::field($one) . ': ' . $this->value(field: $one, value: $value[$one], section: $section),
                array_keys(array_filter(array_intersect_key($value, array_flip(['on', 'position', 'min', 'max', 'channels', 'methods', 'countries', 'products', 'closed', 'name_ar', 'name_en', 'pays', 'shows', 'refunds', 'integration', 'hold_hours'])), static fn (mixed $one): bool => $one !== null)),
            )),
            default => (string) $value,
        };
    }
}
