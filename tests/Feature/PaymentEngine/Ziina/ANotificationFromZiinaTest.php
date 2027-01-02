<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Http\Request;
use Tests\Support\Payments\PaysWithZiina;
use Tests\Support\Payments\SimulatedZiina;
use Tests\TestCase;

/** On a simulator of the documentation. Nothing here was verified with Ziina. */
class ANotificationFromZiinaTest extends TestCase
{
    use PaysWithZiina;

    private const SECRET = 'made-up-secret';

    private SimulatedZiina $ziina;

    private ZiinaConnector $connector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ziina = SimulatedZiina::open();
        $this->ziina->account(token: 'made-up-token');
        $this->connector = app(ZiinaConnector::class);
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

        parent::tearDown();
    }

    public function test_it_is_believed_by_the_secret_of_the_account_over_the_body_as_it_came(): void
    {
        $delivery = $this->ziina->notification($this->started()->providerReference, self::SECRET);

        $this->assertTrue($this->connector->vouchesFor($this->ziinaAccount(), $delivery));
        $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(id: 8, secret: 'secret-of-another'), $delivery), 'one account never answers for another');
        $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(secret: null), $delivery), 'no secret, no belief');
    }

    public function test_a_forged_one_is_not_believed(): void
    {
        $body = (string) json_encode(['event' => 'payment_intent.status.updated', 'data' => ['id' => 'x', 'status' => 'completed']]);
        $signature = hash_hmac('sha256', $body, self::SECRET);

        foreach ([
            'no signature' => SimulatedZiina::delivery($body, null),
            'signed with nothing' => SimulatedZiina::delivery($body, ''),
            'another body' => SimulatedZiina::delivery($body . ' ', null, server: ['HTTP_X_HMAC_SIGNATURE' => $signature]),
            'another secret' => SimulatedZiina::delivery($body, 'guessed'),
            'another address' => SimulatedZiina::delivery($body, self::SECRET, from: '203.0.113.9'),
        ] as $why => $delivery) {
            $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(), $delivery), $why);
        }

        $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(secret: null), SimulatedZiina::delivery($body, '')), 'an empty secret signs for nobody');
    }

    public function test_the_address_is_read_through_the_proxies_the_shop_trusts_and_no_others(): void
    {
        $body = '{"event":"payment_intent.status.updated","data":{"id":"x"}}';
        $through = static fn (string $said): Request => SimulatedZiina::delivery($body, self::SECRET, from: '10.0.0.5', server: ['HTTP_X_FORWARDED_FOR' => $said]);

        $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(), $through(SimulatedZiina::ADDRESS)), 'a header nobody vouches for');

        Request::setTrustedProxies(['10.0.0.5'], Request::HEADER_X_FORWARDED_FOR);
        $this->assertTrue($this->connector->vouchesFor($this->ziinaAccount(), $through(SimulatedZiina::ADDRESS)));
        $this->assertFalse($this->connector->vouchesFor($this->ziinaAccount(), $through(SimulatedZiina::ADDRESS . ', 203.0.113.9')), 'a stranger wrote the first one');
    }

    public function test_it_says_where_to_look_and_the_state_is_read(): void
    {
        $attempt = $this->started();
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $completed = $this->ziina->notification($attempt->providerReference, self::SECRET);

        foreach (range(1, 10) as $ignored) {
            $notice = $this->connector->noticeOf($completed);
            $this->assertSame([$attempt->providerReference, null], [$notice->providerReference, $notice->eventId], 'Ziina numbers no event');
            $this->assertStringNotContainsString(SimulatedZiina::LAST_FOUR, (string) json_encode($notice));
            $this->assertSame(PaymentState::COLLECTED, $this->connector->read($this->ziinaAccount(), $attempt)->state);
        }
    }

    public function test_one_that_comes_late_does_not_undo_what_the_server_says(): void
    {
        $attempt = $this->started();
        $this->ziina->becomes($attempt->providerReference, 'pending');
        $late = $this->ziina->notification($attempt->providerReference, self::SECRET);
        $this->ziina->becomes($attempt->providerReference, 'completed');

        $this->assertSame(PaymentState::WAITING, $this->connector->noticeOf($late)->says->state);
        $this->assertSame(PaymentState::COLLECTED, $this->connector->read($this->ziinaAccount(), $attempt)->state);
    }

    public function test_a_refund_names_its_payment(): void
    {
        $attempt = $this->started();
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $refund = $this->connector->refund($this->ziinaAccount(), $attempt, $this->connector->amount('10', 'AED'), 'one');
        $notice = $this->connector->noticeOf($this->ziina->notification($refund->reference, self::SECRET));

        $this->assertSame([$refund->reference, $attempt->providerReference, null], [$notice->refundReference, $notice->providerReference, $notice->says]);
    }

    public function test_what_is_about_no_payment_is_nothing(): void
    {
        foreach (['', 'not json', '[]', '"text"', '{"event":"payment_intent.status.updated"}', '{"data":{"id":"x"}}', '{"event":"transfer.status.updated","data":{"id":"x"}}', '{"event":["payment_intent.status.updated"],"data":{"id":"x"}}', '{"event":"payment_intent.status.updated","data":{"id":7}}'] as $body) {
            $this->assertNull($this->connector->noticeOf(SimulatedZiina::delivery($body, self::SECRET)), $body);
        }
    }

    private function started(): Attempt
    {
        $attempt = $this->attemptOf(amount: '50.00', currency: 'AED');

        return $this->after($attempt, $this->connector->start($this->ziinaAccount(), $attempt, 'https://shop.example/back', ''));
    }
}
