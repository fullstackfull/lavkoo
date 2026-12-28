<?php

namespace Tests\Feature\SellerCenter;

use App\Services\SellerCenter\Diary;
use Illuminate\Support\Carbon;
use Locale;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** The record of a shop is read by a person: in words, day by day, and ten entries of the same person told once. */
class ADiaryOfAShopIsToldInWordsTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_same_thing_done_again_and_again_is_told_once_with_its_hours(): void
    {
        $days = $this->told([
            $this->entry('auth.signed_in', '2026-12-28 18:00:00'),
            $this->entry('auth.signed_in', '2026-12-28 17:00:00'),
            $this->entry('auth.signed_in', '2026-12-27 09:00:00'),
        ]);

        $this->assertSame(['2026-12-28', '2026-12-27'], array_keys($days));
        $this->assertCount(1, $days['2026-12-28']);
        $this->assertSame([2, '17:00', '18:00'], [$days['2026-12-28'][0]['times'], $days['2026-12-28'][0]['since']->format('H:i'), $days['2026-12-28'][0]['at']->format('H:i')]);
        $this->assertNull($days['2026-12-28'][0]['about'], 'a line about the whole shop does not name it');
    }

    public function test_what_changed_is_told_and_what_stayed_is_not(): void
    {
        $line = $this->told([$this->entry('product.price_changed', '2026-12-28 18:00:00', ['before' => ['unit_price' => 120, 'discount' => 0], 'after' => ['unit_price' => 125, 'discount' => 0], 'subject_type' => 'Product'])])['2026-12-28'][0];

        $this->assertSame([['120', '125']], array_map(static fn (array $change): array => [$change['was'], $change['is']], $line['changes']));
        $this->assertStringContainsString('7', $line['about']);
        $this->assertNull($line['code']);
    }

    public function test_a_thing_that_is_gone_is_told_by_its_name_and_a_list_in_words_and_never_as_code(): void
    {
        $lines = $this->told([
            $this->entry('seller.automation_rule_deleted', '2026-12-28 18:00:00', ['before' => ['name' => 'Test rule', 'cap' => 5], 'after' => null]),
            $this->entry('seller.automation_rule_created', '2026-12-28 17:00:00', ['after' => ['scope' => ['brand_ids' => [3, 4]], 'action_settings' => []]]),
        ])['2026-12-28'];

        $this->assertSame([['Test rule', null]], array_map(static fn (array $change): array => [$change['was'], $change['is']], $lines[0]['changes']));
        $this->assertCount(1, $lines[1]['changes'], 'what was left empty is no news');
        $this->assertStringNotContainsString('{', $lines[1]['changes'][0]['is']);
        $this->assertStringContainsString('3', $lines[1]['changes'][0]['is']);
    }

    public function test_a_value_is_told_as_a_person_says_it(): void
    {
        $line = $this->told([$this->entry('promotion.coupon_created', '2026-12-28 18:00:00', ['after' => [
            'id' => 9, 'seller_id' => 7, 'added_by' => 'seller', 'customer_id' => 0,
            'start_date' => '2026-12-29 00:00:00', 'expire_date' => '2027-01-31 23:59:59', 'offer_active_range_start' => '22:00:59',
            'discount' => '25.50000000', 'min_purchase' => '150.00000000', 'limit' => '10', 'markets' => ['SY' => null],
        ]])])['2026-12-28'][0];

        $this->assertNull($line['code']);
        $this->assertSame([
            dateForItsReaders(Carbon::parse('2026-12-29'), 'j M Y'), dateForItsReaders(Carbon::parse('2027-01-31'), 'j M Y'),
            dateForItsReaders(Carbon::parse('22:00'), 'g:i A'), '25.5', '150', '10', Locale::getDisplayRegion('-SY', app()->getLocale()),
        ], array_column($line['changes'], 'is'));
    }

    public function test_a_switch_is_told_as_on_or_off_and_a_state_by_its_name(): void
    {
        $changes = fn (array $before, array $after): array => $this->told([$this->entry('promotion.coupon_updated', '2026-12-28 18:00:00', ['before' => $before, 'after' => $after])])['2026-12-28'][0]['changes'];

        [$switched] = $changes(['status' => 1], ['status' => '0']);
        $this->assertSame([translate('switched_on'), translate('switched_off')], [$switched['was'], $switched['is']]);
        [$approved] = $changes(['status' => 'pending'], ['status' => 'approved']);
        $this->assertSame([translate('pending'), translate('approved')], [$approved['was'], $approved['is']]);
    }

    public function test_an_action_without_words_is_told_beside_its_code(): void
    {
        $told = (new Diary())->told('something.nobody_wrote_words_for');

        $this->assertSame('something.nobody_wrote_words_for', $told['code']);
        $this->assertNotSame($told['code'], $told['what']);
    }

    /** @param array<string, mixed> $with */
    private function entry(string $action, string $at, array $with = []): array
    {
        return [...['id' => 1, 'created_at' => $at, 'action' => $action, 'actor_type' => 'seller', 'actor_name' => 'Layan', 'subject_type' => 'Seller', 'subject_id' => 7, 'before' => null, 'after' => null], ...$with];
    }

    /** @param list<array<string, mixed>> $entries */
    private function told(array $entries): array
    {
        return (new Diary())->days($entries);
    }
}
