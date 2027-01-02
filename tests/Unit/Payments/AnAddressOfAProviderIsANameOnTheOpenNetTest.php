<?php

namespace Tests\Unit\Payments;

use App\Services\Payments\AddressOfAProvider;
use Tests\TestCase;

/** {@see \Tests\Feature\Payments\KeysAreSentToNoAddressOfThisNetworkTest} drives the doors. Here stands what they ask. */
class AnAddressOfAProviderIsANameOnTheOpenNetTest extends TestCase
{
    public function test_the_call_goes_to_the_address_that_was_judged_and_follows_nothing(): void
    {
        $connection = (new AddressOfAProvider(resolver: static fn (): array => ['203.0.113.10']))->connection(gateway: 'paytabs', address: 'https://secure.provider.example/pay');

        $this->assertSame(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ['secure.provider.example:443:203.0.113.10']]], $connection);
    }

    public function test_an_address_is_one_of_a_provider_by_its_whole_name_alone(): void
    {
        $hosts = ['pos.provider.example'];

        $this->assertTrue(AddressOfAProvider::isOneOf(address: 'https://POS.provider.example/v1', hosts: $hosts));
        $this->assertTrue(AddressOfAProvider::isOneOf(address: 'https://pos.provider.example:443', hosts: $hosts));
        foreach ([
            'https://provider.example', 'https://other.pos.provider.example', 'https://pos.provider.example.other.example', 'http://pos.provider.example',
            'https://pos.provider.example:8443', 'https://pos.provider.example@other.example', 'https://someone@pos.provider.example', '',
        ] as $address) {
            $this->assertFalse(AddressOfAProvider::isOneOf(address: $address, hosts: $hosts), $address);
        }
        $this->assertFalse(AddressOfAProvider::isOneOf(address: 'https://pos.provider.example', hosts: []));
        $this->assertFalse(AddressOfAProvider::isOneOf(address: 'https://127.0.0.1', hosts: ['127.0.0.1']));
    }

    public function test_the_stand_in_of_a_test_world_is_asked_only_by_a_server_that_was_declared_one(): void
    {
        $provider = new AddressOfAProvider(resolver: static fn (): array => []);
        config(['test_world.database' => '', 'test_world.payments.address' => 'http://127.0.0.1:8099']);
        $this->assertNull($provider->connection(gateway: 'paytabs', address: 'http://127.0.0.1:8099/payment/request'));

        config(['test_world.database' => 'a_world']);
        $this->assertSame([], $provider->connection(gateway: 'paytabs', address: 'http://127.0.0.1:8099/payment/request'));
        $this->assertNull($provider->connection(gateway: 'paytabs', address: 'http://127.0.0.1:80990/payment/request'));
        $this->assertNull($provider->connection(gateway: 'paytabs', address: 'http://127.0.0.1:3306/payment/request'));
    }
}
