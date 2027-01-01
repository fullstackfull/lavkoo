<?php

namespace Tests\Feature\Fulfillment\Direct;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ExternalOperations;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\OpensDirectAccounts;

/** Aramex and Mylerz describe themselves from what was read, and where nothing was read they say what is missing. */
class WhatTheCompaniesSayOfThemselvesTest extends FulfillmentTestCase
{
    use OpensDirectAccounts;

    /** @return array<string, array{0: string}> */
    public static function companies(): array
    {
        return ['Aramex' => ['aramex'], 'Mylerz' => ['mylerz']];
    }

    #[DataProvider('companies')]
    public function test_what_is_documented_has_its_source_and_what_is_not_says_what_to_ask(string $company): void
    {
        $described = app(ProviderRegistry::class)->describe($company);
        $words = require base_path('resources/lang/en/new-messages.php');
        $missing = [...$described->missing, ...$described->branches[0]->missing];

        foreach ([...$described->roles, ...$described->operations] as $one) {
            $missing = [...$missing, ...$one->missing];
            $one->state === HowFarDocumented::Documented ? $this->assertNotNull($one->evidence) : $this->assertNotSame([], $one->missing);
        }
        foreach (array_unique($missing) as $key) {
            $this->assertArrayHasKey($key, $words);
        }
        $this->assertSame([], array_filter($described->roles, static fn ($role): bool => $role->role === CarrierRole::Supply), 'neither sells goods');
    }

    public function test_every_call_to_aramex_belongs_to_an_operation_and_every_operation_to_a_call_that_is_classed(): void
    {
        $calls = array_unique(array_merge(...array_column(app(ProviderRegistry::class)->describe('aramex')->operations, 'calls')));
        $classed = array_keys(array_filter(ExternalOperations::declaredBy(), static fn (string $call): bool => str_starts_with($call, 'aramex_'), ARRAY_FILTER_USE_KEY));

        $this->assertEqualsCanonicalizing($classed, $calls);
    }

    /** @return array<string, array{0: string, 1: CarrierRole}> */
    public static function rolesThatWait(): array
    {
        return [
            'a warehouse of Aramex' => ['aramex', CarrierRole::Storage], 'packing at Aramex' => ['aramex', CarrierRole::Packing], 'cash of Aramex' => ['aramex', CarrierRole::CashAtTheDoor],
            'goods of Aramex' => ['aramex', CarrierRole::Supply], 'delivery of Mylerz' => ['mylerz', CarrierRole::DeliveryInside], 'Mylerz abroad' => ['mylerz', CarrierRole::DeliveryAbroad],
        ];
    }

    #[DataProvider('rolesThatWait')]
    public function test_a_role_without_a_contract_cannot_be_given(string $company, CarrierRole $role): void
    {
        $this->directTables();
        $account = new AccountOfACompany(provider: $company, id: CarrierAccountBook::of($company)->open(name: 'One', branch: 'EG', environment: CarrierEnvironment::Test)->id);

        $this->expectException(NotAllowed::class);
        app(WhatAnAccountMayDo::class)->giveRole($account, $role, isGiven: true);
    }
}
