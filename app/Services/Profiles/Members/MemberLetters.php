<?php

namespace App\Services\Profiles\Members;

use App\Jobs\WriteToACreator;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileLetter;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\ProfileStatement;
use App\Models\Seller;
use App\Services\Notification\MessageLanguage;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSettingWords;
use Closure;
use Illuminate\Support\Facades\Schema;

/**
 * What somebody who looks after a page is written about it: only what the shop has turned on, each kind by itself, about their own page alone, once, and in the language they
 * read. It invites to nothing, so it asks for no consent; followers and customers are never written to from here.
 */
class MemberLetters
{
    public const ACCEPTED = 'accepted';
    public const STOPPED = 'stopped';
    public const APPROVED = 'approved';
    public const REFUSED = 'refused';
    public const FIGURES = 'figures';
    public const PAID = 'paid';

    private const DAYS_OF_THE_FIGURES = 30;

    public function __construct(private readonly ProfileSettings $settings, private readonly CreditFigures $figures, private readonly MessageLanguage $language)
    {
    }

    public function accepted(ProfileMember $member): void
    {
        $this->write($member, self::ACCEPTED, now()->toDateTimeString(), static fn (): array => [
            translate('you_look_after_your_own_page_now'),
            [translate('sign_in_with_your_email_and_your_password'), route('member.login')],
        ]);
    }

    public function stopped(ProfileMember $member): void
    {
        $this->write($member, self::STOPPED, now()->toDateTimeString(), static fn (): array => [
            translate('you_no_longer_look_after_the_page'),
            [translate('the_shop_closed_your_way_in_and_the_page_itself_stays'), translate('if_you_think_this_is_a_mistake_write_to_the_shop')],
        ]);
    }

    /** @param list<string> $parts what of it reached the page */
    public function approved(ProfileChangeRequest $request, array $parts): void
    {
        $this->write($this->askedBy($request), self::APPROVED, self::decision($request), static fn (): array => [
            translate('your_changes_are_on_the_page'),
            [translate('the_shop_approved') . ': ' . sideBySide(array_map(ProfileSettingWords::ability(...), $parts)), route('member.page')],
        ]);
    }

    public function refused(ProfileChangeRequest $request): void
    {
        $this->write($this->askedBy($request), self::REFUSED, self::decision($request), static fn (): array => [
            translate('your_changes_came_back_to_you'),
            [translate('the_shop_wrote') . ': ' . $request->reason, translate('change_them_and_send_them_again'), route('member.page')],
        ]);
    }

    /** What the last days brought, exactly as their own page of links tells it: a figure so small that it could name somebody is not said. */
    public function figures(ProfileMember $member): bool
    {
        if (!$this->settings->get('links.on') || !$this->settings->get('links.seen') || $member->profile === null) {
            return false;
        }
        $told = $this->figures->shownTo($member->profile, self::DAYS_OF_THE_FIGURES);
        $figure = static fn (int|string|null $many): string => is_int($many) ? number_format($many) : translate('fewer_than') . ' ' . $told['least'];

        return $told['since'] !== null && $this->write($member, self::FIGURES, now()->format('Y-m'), static fn (): array => [
            translate('what_your_links_and_coupons_brought'),
            array_filter([
                translate('in_the_last_days') . ': ' . countOf(of: 'day', count: self::DAYS_OF_THE_FIGURES),
                $told['openings'] === null ? null : translate('times_a_link_was_opened') . ': ' . $figure($told['openings']),
                translate('orders') . ': ' . $figure($told['orders']),
                ...array_map(static fn (array $sale): string => translate('paid_for_the_products') . ': ' . amountWithCode(amount: orderAmount(order: $sale, amount: $sale['amount']), currencyCode: orderCurrencyCode($sale)), $told['sales']),
                route('member.links'),
            ]),
        ]);
    }

    public function paid(ProfileStatement $statement): void
    {
        $member = ProfileMember::query()->where('profile_id', $statement->profile_id)->first();
        $member === null || $this->write($member, self::PAID, (string) $statement->id, static fn (): array => [
            translate('a_payment_to_you_was_recorded'),
            [
                translate('amount') . ': ' . amountWithCode(amount: $statement->to_pay, currencyCode: $statement->currency),
                translate('day_it_was_paid') . ': ' . dateForItsReaders($statement->paid_on, 'j F Y'),
                translate('number_of_the_statement') . ': ' . $statement->reference,
            ],
        ]);
    }

    /** @param Closure(): array{0: string, 1: array<string>} $words the subject and the lines, asked for in the language of the reader */
    private function write(?ProfileMember $member, string $kind, string $about, Closure $words): bool
    {
        $account = $member?->account;
        if ($account === null || blank($account->email) || $account->status !== Seller::MEMBER || !$this->settings->get('system.on') || !$this->settings->get("letters.$kind")) {
            return false;
        }
        if (($member->state !== ProfileMember::ACTIVE && $kind !== self::STOPPED) || !Schema::hasTable('profile_letters')) {
            return false;
        }
        // Kept before it leaves: a run that is repeated finds it here and writes nothing.
        if (ProfileLetter::query()->insertOrIgnore(['member_id' => $member->id, 'kind' => $kind, 'about' => $about, 'created_at' => now(), 'updated_at' => now()]) === 0) {
            return false;
        }
        $language = $this->language->of(userType: 'seller', sentTo: $account->email);
        [$subject, $lines] = $this->language->write(language: $language, callback: $words);
        rescue(static fn () => WriteToACreator::dispatch($account->email, $subject, implode("\n\n", $lines), $language)->afterCommit());

        return true;
    }

    /** The same request may come back and be sent again, and each answer to it is one of its own. */
    private static function decision(ProfileChangeRequest $request): string
    {
        return $request->id . ':' . $request->decided_at?->getTimestamp();
    }

    private function askedBy(ProfileChangeRequest $request): ?ProfileMember
    {
        return ProfileMember::query()->where(['seller_id' => $request->seller_id, 'profile_id' => $request->profile_id])->first();
    }
}
