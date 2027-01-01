<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\CarrierAccount;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\VerifiedForCash;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Support\ProviderConfig;
use PHPUnit\Framework\Attributes\DataProvider;

/** The proof of the role "cash at the door" is the one answer whether a company's account pays out what it collects. Nobody ticks it a second time elsewhere. */
class CashWaitsForItsProofTest extends EntrustedTestCase
{
    /** @return array<string, array{string}> */
    public static function companies(): array
    {
        return ['Bosta' => ['bosta'], 'Flextock' => ['flextock'], 'Mylerz' => ['mylerz'], 'Aramex' => ['aramex'], 'a branch of M5AZN' => ['m5azn']];
    }

    #[DataProvider('companies')]
    public function test_cash_is_closed_until_it_is_proved_and_given_and_closed_again_when_the_proof_is_taken_back(string $provider): void
    {
        [$account, $service] = $this->newAccountOf($provider);

        $this->assertFalse($this->isVerified($provider, $account, $service), 'nobody has proved anything yet, whatever the old setting says');
        $this->provesCash($provider, $account->id, $service, isGiven: false);
        $this->assertFalse($this->isVerified($provider, $account, $service), 'proved, and not given');
        $this->provesCash($provider, $account->id, $service);
        $this->assertTrue($this->isVerified($provider, $account, $service));
        $this->provesCash($provider, $account->id, $service, isProved: false);
        $this->assertFalse($this->isVerified($provider, $account, $service), 'the proof was taken back');
    }

    public function test_oto_answers_by_the_same_proof(): void
    {
        foreach (glob(database_path('migrations/2027_09_04_*.php')) as $migration) {
            (require $migration)->up();
        }
        OtoSchema::flush();
        $id = app(OtoAccounts::class)->open('Made up', OtoEnvironment::cases()[0])->id;
        app(OtoAccounts::class)->save(id: $id, settings: ['cod_verified' => true]);
        $isVerified = static fn (): bool => app(VerifiedForCash::class)->isVerified(app(OtoAccounts::class)->account($id));

        $this->assertFalse($isVerified());
        $this->provesCash('oto', $id);
        $this->assertTrue($isVerified());
        $this->provesCash('oto', $id, isProved: false);
        $this->assertFalse($isVerified());
    }

    public function test_torod_and_the_first_account_of_m5azn_keep_the_setting_of_their_page(): void
    {
        foreach ([ProviderCode::TorodPoint, ProviderCode::M5azn] as $carrier) {
            foreach ([false, true] as $isTicked) {
                $this->enableProvider($carrier, ['cod_verified' => $isTicked]);
                $this->assertSame($isTicked, app(VerifiedForCash::class)->isVerified(app(ProviderConnectionManager::class)->config($carrier)), $carrier->value);
            }
        }
    }

    public function test_a_parcel_collects_nothing_once_the_proof_is_taken_back(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->assertSame(150.0, (float) $this->parcelOf($this->cashOrder(150), $account)->cod_amount);

        $this->provesCash($account->provider, $account->id, $account->service->value, isProved: false);

        $this->assertRefused('it_is_not_proved_that_this_account_pays_out_its_cash', fn () => $this->parcelOf($this->cashOrder(150, orderId: 101), $account));
        $this->assertSame(0.0, (float) $this->parcelOf($this->orderOf([1 => [1, 90.0]], orderId: 102), $account)->cod_amount, 'a paid order goes on as before');
    }

    /** @return array{CarrierAccount, string|null} an account that is on, with the old setting ticked, and the first of its services that offers cash by itself */
    private function newAccountOf(string $provider): array
    {
        $describes = app(ProviderRegistry::class)->describe($provider);
        $book = CarrierAccountBook::of($provider);
        $account = $book->open(name: 'Made up', branch: $describes->branches[0]->code, environment: CarrierEnvironment::Live);
        $book->save(id: $account->id, enabled: true, settings: ['cod_verified' => true]);
        $service = collect($describes->services)->first(static fn (CarrierService $one): bool => !in_array($describes->role(CarrierRole::CashAtTheDoor, $one->code)?->state, [null, HowFarDocumented::NotOffered], true));

        return [$account, $service?->code];
    }

    private function isVerified(string $provider, CarrierAccount $account, ?string $service): bool
    {
        $config = CarrierAccountBook::of($provider)->account($account->id);
        $this->assertInstanceOf(ProviderConfig::class, $config);

        return app(VerifiedForCash::class)->isVerified($config, $service);
    }
}
