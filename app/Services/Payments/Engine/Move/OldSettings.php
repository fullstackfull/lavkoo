<?php

namespace App\Services\Payments\Engine\Move;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\PaymentGatewayMode;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the settings before the engine say of a gateway: the account of a country where it has one, and the keys all shops share where it has none. */
#[Singleton]
final class OldSettings
{
    public function __construct(private readonly GatewayAccountRegistry $accounts, private readonly PaymentGatewayMode $modes)
    {
    }

    public function environment(string $gateway): string
    {
        return $this->modes->of(gateway: $gateway);
    }

    public function accountOf(string $gateway, string $market): ?PaymentGatewayAccount
    {
        return $this->accounts->forStorefront(country: $market, gateway: $gateway, environment: $this->environment(gateway: $gateway));
    }

    /** @return array<string, string> the shared keys a form of this gateway has a field for; a field they do not fill is left out */
    public function sharedKeys(GatewayDescription $gateway): array
    {
        $row = Schema::hasTable('addon_settings')
            ? DB::table('addon_settings')->where(['key_name' => $gateway->key, 'settings_type' => 'payment_config'])->first()
            : null;
        $stored = $row === null ? null : json_decode((string) ($this->environment(gateway: $gateway->key) === 'live' ? $row->live_values : $row->test_values), true);
        if (!is_array($stored)) {
            return [];
        }
        $names = array_map(static fn (CredentialField $field): string => $field->name, $gateway->fields);

        return array_filter(array_map(self::plain(...), array_intersect_key($stored, array_flip($names))), static fn (string $value): bool => $value !== '');
    }

    /** One gateway writes its keys encrypted into the shared settings and the rest do not, and an older save of that one is plain as well. */
    private static function plain(mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        try {
            return $value === '' ? '' : Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }
}
