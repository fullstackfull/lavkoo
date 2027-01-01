<?php

namespace Tests\Feature\PaymentEngine\Iraq\ZainCash;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentNotice;
use PHPUnit\Framework\Attributes\DataProvider;

/** What ZainCash tells the shop through its one door. Against a simulator alone. */
final class ANotificationFromZainCashTest extends ZainCashTestCase
{
    public function test_the_same_one_ten_times_settles_once_and_a_late_one_changes_nothing(): void
    {
        $attempt = $this->started();
        $late = $this->zain->notification($this->zain->becomes($attempt->id, 'OTP_SENT'));
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->zain->notification($number))->assertOk();
        }
        $this->isTold($late)->assertOk();

        $this->assertSettledOnce($attempt, $number);
        $this->assertSame(10, (int) PaymentNotice::query()->where('event', 'status_changed_success')->sole()->deliveries);
    }

    /** What a notification says is never believed. It is the reason to ask, and ZainCash answers what is so. */
    public function test_a_signed_success_that_zaincash_does_not_confirm_is_no_money(): void
    {
        $attempt = $this->started();
        $signed = $this->zain->notification($this->zain->becomes($attempt->id, 'SUCCESS'));
        $this->zain->becomes($attempt->id, 'FAILED');
        $this->isTold($signed)->assertOk();

        $this->assertStands(PaymentState::FAILED, $attempt);
    }

    #[DataProvider('forgeries')]
    public function test_one_signed_by_another_or_in_another_way_is_refused_and_not_kept(string $key, string $algorithm): void
    {
        $attempt = $this->started();
        $asked = count($this->zain->asked);
        $this->isTold($this->zain->notification($this->zain->becomes($attempt->id, 'SUCCESS'), signedWith: $key, algorithm: $algorithm))->assertUnauthorized();

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertSame([$asked, 0], [count($this->zain->asked), PaymentNotice::query()->count()]);
    }

    public static function forgeries(): array
    {
        return [
            'another key' => ['a-key-of-nobody', 'HS256'],
            'no signature, as it says itself' => ['made-up-key-of-C-1', 'none'],
            'another way of signing' => ['made-up-key-of-C-1', 'HS512'],
        ];
    }

    #[DataProvider('bodies')]
    public function test_what_is_no_signed_word_is_refused(string $body): void
    {
        $this->isTold(['content' => $body])->assertUnauthorized();
    }

    public static function bodies(): array
    {
        return [[''], ['[]'], ['{"webhook_token": 1}'], ['{"webhook_token": "a.b"}'], ['{"webhook_token": "a.b.c"}'], ['{"webhook_token": "a.b.c.d"}']];
    }

    public function test_a_word_whose_content_was_changed_is_refused(): void
    {
        $attempt = $this->started();
        $token = json_decode($this->zain->notification($this->zain->becomes($attempt->id, 'FAILED'))['content'], true)['webhook_token'];
        $other = json_decode($this->zain->notification($this->zain->becomes($attempt->id, 'SUCCESS'), signedWith: 'x')['content'], true)['webhook_token'];
        $mixed = implode('.', [explode('.', $token)[0], explode('.', $other)[1], explode('.', $token)[2]]);
        $this->isTold(['content' => json_encode(['webhook_token' => $mixed])])->assertUnauthorized();

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_one_of_another_account_is_refused_here_and_heard_there(): void
    {
        $there = $this->aClient('C-2', market: 'KW');
        $attempt = $this->started(market: 'KW');
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');

        $this->isTold($this->zain->notification($number))->assertUnauthorized();
        // Signed with the key of this account it is authentic here, and still about no payment of this account.
        $this->isTold($this->zain->notification($number, signedWith: 'made-up-key-of-C-1'));
        $this->assertStands(PaymentState::WAITING, $attempt);

        $this->isTold($this->zain->notification($number), at: $there)->assertOk();
        $this->assertSettledOnce($attempt, $number);
    }
}
