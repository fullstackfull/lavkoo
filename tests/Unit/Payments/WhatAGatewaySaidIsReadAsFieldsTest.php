<?php

namespace Tests\Unit\Payments;

use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayAnswer;
use App\Services\Payments\GatewayTransactionState;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What a gateway said is read as fields, and whatever came in no such shape reads as fields that are not there.
 *
 * Every gateway that asks its provider reads the answer through this one class, so a word in the place of a list, an error page and a connection that was
 * lost are each the same thing to it: nothing that says what became of the money.
 */
class WhatAGatewaySaidIsReadAsFieldsTest extends TestCase
{
    private const ADDRESS = 'https://gateway.of.the.test/status';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_a_field_is_read_by_its_name_or_its_path_as_text(): void
    {
        $answer = GatewayAnswer::of(decoded: ['status' => ' VALID ', 'amount' => 100.5, 'paid' => true, 'order' => ['id' => 7], 'none' => null]);

        $this->assertFalse($answer->isEmpty());
        $this->assertSame(['VALID', '100.5', '1', '7'], [$answer->text('status'), $answer->text('amount'), $answer->text('paid'), $answer->text('order.id')]);
        $this->assertSame(['', '', '', ''], [$answer->text('order'), $answer->text('none'), $answer->text('status.id'), $answer->text('not-there')]);
    }

    /** @return array<string, array{mixed}> */
    public static function anythingButFields(): array
    {
        return ['nothing' => [null], 'a word' => ['VALID'], 'a number' => [1], 'yes' => [true], 'an empty list' => [[]]];
    }

    #[DataProvider('anythingButFields')]
    public function test_an_answer_in_no_such_shape_has_no_field_and_confirms_nothing(mixed $decoded): void
    {
        $answer = GatewayAnswer::of(decoded: $decoded);

        $this->assertTrue($answer->isEmpty());
        $this->assertSame('', $answer->text('status'));
        $this->assertSame([], $answer->signedValues());
        $this->assertTrue($this->readAsPaid($answer)->isUnknown());
    }

    public function test_an_amount_in_whole_units_is_read_in_the_smallest_coin_of_its_currency(): void
    {
        $dinars = GatewayAnswer::of(decoded: ['id' => 'T-1', 'amount' => '10.234', 'currency' => 'KWD', 'order' => 'the-payment']);

        $asShipped = $this->readAsPaid($dinars);
        config([CurrencyMinorUnit::SWITCH => true]);
        $inFils = $this->readAsPaid($dinars);

        $this->assertTrue($asShipped->isPaid() && $inFils->isPaid());
        $this->assertSame(['T-1', 'KWD', 'the-payment'], [$inFils->reference, $inFils->currency, $inFils->merchantReference]);
        $this->assertEquals([1023, 10234], [$asShipped->minorUnits, $inFils->minorUnits]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function aConfirmationWithSomethingMissing(): array
    {
        return [
            'no transaction' => [['id' => '']],
            'no currency' => [['currency' => null]],
            'no amount' => [['amount' => null]],
            'an amount in words' => [['amount' => 'a hundred']],
            'an amount in a list' => [['amount' => ['100']]],
        ];
    }

    #[DataProvider('aConfirmationWithSomethingMissing')]
    public function test_a_confirmation_that_leaves_out_what_was_taken_is_none(array $changes): void
    {
        $answer = GatewayAnswer::of(decoded: array_replace(['id' => 'T-1', 'amount' => '100.00', 'currency' => 'SAR'], $changes));

        $this->assertTrue($this->readAsPaid($answer)->isUnknown());
    }

    public function test_a_call_is_made_with_a_time_limit_and_follows_no_redirect(): void
    {
        config(['gcc.storefronts.payment_accounts.inquiry.connect_timeout' => 3, 'gcc.storefronts.payment_accounts.inquiry.timeout' => 7]);
        $limits = [];
        Http::fake([self::ADDRESS => static function (SentRequest $request, array $options) use (&$limits) {
            $limits = array_intersect_key($options, array_flip(['connect_timeout', 'timeout', 'allow_redirects']));

            return Http::response(['status' => 'VALID'], 200);
        }]);

        $answer = $this->asks();

        $this->assertSame('VALID', $answer->text('status'));
        $this->assertEquals(['connect_timeout' => 3, 'timeout' => 7, 'allow_redirects' => false], $limits);
        Http::assertSent(static fn (SentRequest $request): bool => $request->hasHeader('Accept', 'application/json'));
    }

    /** @return array<string, array{callable}> */
    public static function noAnswer(): array
    {
        return [
            'the connection was lost' => [static fn (): mixed => Factory::failedConnection()],
            'the call was refused' => [static fn (): mixed => Http::response(['status' => 'VALID'], 401)],
            'an error page' => [static fn (): mixed => Http::response('<html></html>', 502)],
            'a redirect' => [static fn (): mixed => Http::response(['status' => 'VALID'], 302, ['Location' => 'https://another.host.of.the.test'])],
            'a page where an answer belongs' => [static fn (): mixed => Http::response('<html></html>', 200)],
            'nothing' => [static fn (): mixed => Http::response('', 200)],
        ];
    }

    #[DataProvider('noAnswer')]
    public function test_a_call_that_was_not_answered_has_no_field(callable $answer): void
    {
        Http::fake([self::ADDRESS => $answer()]);

        $this->assertTrue($this->asks()->isEmpty());
    }

    /** A signature is over what was sent, so nothing of it is trimmed, dropped or taken from the address of a form. */
    public function test_a_return_is_read_as_it_was_sent(): void
    {
        $posted = Request::create(uri: '/return?payment_id=ours', method: 'POST', content: 'a=+1+&b=&c[]=x');
        $inTheAddress = Request::create(uri: '/return?a=+1+&b=');
        $inParts = Request::create(uri: '/return?payment_id=ours', method: 'POST', parameters: ['a' => '1'], content: '');

        $this->assertSame(['a' => ' 1 ', 'b' => ''], GatewayAnswer::sentIn(request: $posted)->signedValues());
        $this->assertSame(['a' => ' 1 ', 'b' => ''], GatewayAnswer::sentIn(request: $inTheAddress)->signedValues());
        $this->assertSame(['a' => '1'], GatewayAnswer::sentIn(request: $inParts)->signedValues());
    }

    private function asks(): GatewayAnswer
    {
        return GatewayAnswer::to(gateway: 'the_gateway', call: static fn (PendingRequest $http): Response => $http->get(self::ADDRESS));
    }

    private function readAsPaid(GatewayAnswer $answer): GatewayTransactionState
    {
        return $answer->paidInWholeUnits(reference: 'id', amount: 'amount', currency: 'currency', merchantReference: $answer->text('order'));
    }
}
