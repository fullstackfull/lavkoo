<?php

namespace Tests\Feature\PaymentEngine\Iraq\QiCard;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentNotice;
use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use App\Services\Payments\Iraq\QiCard\QiCardConnector;
use PHPUnit\Framework\Attributes\DataProvider;

/** What Qi Card tells the shop through its one door. Against a simulator alone. */
final class ANotificationFromQiCardTest extends QiCardTestCase
{
    public function test_the_same_one_ten_times_settles_once_and_a_late_one_changes_nothing(): void
    {
        $attempt = $this->started();
        $this->qi->becomes($attempt->id, 'AUTHENTICATION_STARTED');
        $late = $this->qi->notification($this->qi->numberOf($attempt->id));
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->qi->notification($number))->assertOk();
        }
        $this->isTold($late)->assertOk();

        $this->assertSettledOnce($attempt, $number);
        $this->assertSame(10, (int) PaymentNotice::query()->where('event', 'payment_success')->sole()->deliveries);
    }

    /** What a notification says is never believed. It is the reason to ask, and Qi Card answers what is so. */
    public function test_a_signed_success_that_qi_card_does_not_confirm_is_no_money(): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $signed = $this->qi->notification($number);
        $this->qi->becomes($attempt->id, 'FAILED');
        $this->isTold($signed)->assertOk();

        $this->assertStands(PaymentState::FAILED, $attempt);
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('forgeries')]
    public function test_one_that_was_changed_or_signed_by_another_is_refused_and_not_kept(array $as, ?string $signature): void
    {
        $attempt = $this->started();
        $asked = count($this->qi->asked);
        $notification = $this->qi->notification($this->qi->becomes($attempt->id, 'SUCCESS'), $as);
        if ($signature !== null) {
            $notification['headers']['HTTP_X_SIGNATURE'] = $signature;
        }
        $this->isTold($notification)->assertUnauthorized();

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertSame([$asked, 0], [count($this->qi->asked), PaymentNotice::query()->count()]);
    }

    public static function forgeries(): array
    {
        return [
            'another sum' => [['amount' => 1], null],
            'another state' => [['status' => 'FAILED'], null],
            'another payment' => [['paymentId' => '11111111-1111-4111-8111-111111111111'], null],
            'another currency' => [['currency' => 'USD'], null],
            'another day' => [['creationDate' => '2027-01-02T10:00:00'], null],
            'a sum that is none' => [['amount' => 'much'], null],
            'no signature' => [[], ''],
            'a signature that is none' => [[], 'bm90IGEgc2lnbmF0dXJl'],
        ];
    }

    public function test_one_of_another_terminal_is_refused_here_and_heard_there(): void
    {
        $there = $this->aTerminal('T-2', market: 'KW');
        $attempt = $this->started(market: 'KW');
        $notification = $this->qi->notification($this->qi->becomes($attempt->id, 'SUCCESS'));

        $this->isTold($notification)->assertUnauthorized();
        $this->assertStands(PaymentState::WAITING, $attempt);
        $notification['headers']['HTTP_X_TERMINAL_ID'] = 'T-1';
        $this->isTold($notification, at: $there)->assertUnauthorized();

        $notification['headers']['HTTP_X_TERMINAL_ID'] = 'T-2';
        $this->isTold($notification, at: $there)->assertOk();
        $this->assertSettledOnce($attempt, $this->qi->numberOf($attempt->id));
    }

    #[DataProvider('places')]
    public function test_the_sum_may_be_signed_with_the_places_its_pages_write(string $places): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->qi->notification($number, places: $places))->assertOk();

        $this->assertSettledOnce($attempt, $number);
    }

    public static function places(): array
    {
        return ['three' => ['000'], 'two' => ['00'], 'none' => ['']];
    }

    public function test_one_that_comes_before_its_payment_is_known_is_kept_and_settles(): void
    {
        $this->qi->isSilent = true;
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->qi->notification($number));
        $this->assertStands(PaymentState::WAITING, $attempt);

        $this->qi->isSilent = false;
        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_without_the_public_key_none_is_believed_and_the_money_is_found_by_asking(): void
    {
        $account = $this->aShopInDinars(
            connector: app(QiCardConnector::class),
            merchant: 'T-3',
            secrets: array_diff_key($this->qi->terminal('T-3'), ['public_key' => 1]),
            market: 'KW',
        );
        $attempt = $this->started(market: 'KW');
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->qi->notification($number), at: $account)->assertUnauthorized();
        $this->assertStands(PaymentState::WAITING, $attempt);

        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }
}
