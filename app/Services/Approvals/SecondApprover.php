<?php

namespace App\Services\Approvals;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Services\ApprovalEngine;
use App\Services\AuditLogger;
use App\Services\Markets\MarketRegister;
use App\Services\Platform\Policy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a critical action of the panel waits for a second person, and the one place that decides it (G-14).
 *
 * The shop's policy says for which actions ({@see GuardedAction::policy()}) and, for money going back to a customer, from which amount in
 * which currency. Everything ships off, and off is a read of the settings the page has already loaded and nothing more.
 *
 * With it on, the first attempt opens a request and changes nothing. Another administrator approves it in the inbox. The same person then
 * makes the same change again and it goes through ONCE: the approval is spent by one conditional UPDATE in the moment it lets a change by,
 * so of two attempts that arrive together one passes and the other is told it is spent. A second click a moment later is told the same. It
 * stays spent whatever comes of the attempt, because one that broke half way is one nobody may repeat without being asked again.
 *
 * What was approved and what is done are held together by the fingerprint ({@see ChangeFingerprint}): anything else about the change makes it
 * another change, which waits for a second person of its own.
 *
 * Where the tables are not there it REFUSES. A policy that asks for a second person and cannot keep what that person said is not a policy
 * that has been satisfied.
 */
final class SecondApprover
{
    /** The field a change carries in, in words, why it is asked for. */
    public const REASON_FIELD = 'approval_reason';

    public const LONGEST_REASON = 500;

    /**
     * The amount from which money going back to a customer needs a second person, one setting for each currency a shop of this platform starts out
     * selling in. What is large is a finance decision, and no single figure is the same money in two currencies.
     */
    private const REFUND_AMOUNTS = [
        'SAR' => 'second_approver_refund_amount_sar',
        'AED' => 'second_approver_refund_amount_aed',
        'KWD' => 'second_approver_refund_amount_kwd',
        'QAR' => 'second_approver_refund_amount_qar',
        'BHD' => 'second_approver_refund_amount_bhd',
        'OMR' => 'second_approver_refund_amount_omr',
        'IQD' => 'second_approver_refund_amount_iqd',
        'SYP' => 'second_approver_refund_amount_syp',
        'EUR' => 'second_approver_refund_amount_eur',
    ];

    /** Below the smallest part of any currency. */
    private const ANY_AMOUNT = 0.0001;

    /**
     * How long, in seconds, a change that went through answers for itself. Within it the same change is a second click on the same button and
     * is told the approval is spent; after it, it is the same change asked for again, and opens a request of its own.
     */
    private const A_SECOND_CLICK = 60;

    public function __construct(
        private readonly Policy $policy,
        private readonly ApprovalEngine $engine,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isOn(GuardedAction $action): bool
    {
        return $action->policy() !== null && (bool) $this->policy->get($action->policy());
    }

    /**
     * The amount from which a refund in this currency needs a second person, or zero while it needs none.
     *
     * Finance has said nothing about the money of a market that was added from the panel. While it asks for a second person in any currency at all, every
     * refund in that money needs one: an amount set for another currency is not the same money.
     */
    public function refundAmount(?string $currency): float
    {
        $code = strtoupper(trim((string) $currency));
        $setting = self::REFUND_AMOUNTS[$code] ?? null;

        return match (true) {
            $setting !== null => $this->policy->float($setting),
            in_array($code, MarketRegister::addedCurrencies(), true) && $this->anAmountIsSet() => self::ANY_AMOUNT,
            default => 0.0,
        };
    }

    private function anAmountIsSet(): bool
    {
        return collect(self::REFUND_AMOUNTS)->contains(fn (string $setting): bool => $this->policy->float($setting) > 0.0);
    }

    /**
     * Whether the form of an action has something to say about a second person. A refund is asked by its currency, or, where the screen does
     * not know the currency yet, by whether any amount is set at all.
     */
    public function mayAskFor(GuardedAction $action, ?string $currency = null): bool
    {
        return match (true) {
            $action !== GuardedAction::Refund => $this->isOn(action: $action),
            $currency !== null => $this->refundAmount(currency: $currency) > 0.0,
            default => $this->anAmountIsSet(),
        };
    }

    /**
     * Why this change is not made now, as a sentence for the person who asked, or null when it may go ahead.
     *
     * Asked immediately before the change is made and never earlier: the answer null SPENDS the approval.
     */
    public function whyItWaits(GuardedChange $change, Admin $asker, ?string $reason): ?string
    {
        if (!self::tablesAreReady()) {
            return translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations');
        }

        $liveKey = ChangeFingerprint::of(change: $change, askerId: (int) $asker->getKey());
        $request = ApprovalRequest::query()->where('live_key', $liveKey)->first();

        if ($request !== null && $this->isOver(request: $request)) {
            $this->close(request: $request);
            $request = null;
        }

        return match (true) {
            $request === null => $this->ask(change: $change, asker: $asker, reason: $reason, liveKey: $liveKey),
            $request->used_at !== null => $this->alreadyUsed(request: $request),
            $request->isApproved() => $this->spend(request: $request, change: $change),
            default => $this->stillWaiting(reference: $request->reference),
        };
    }

    /** Whether somebody has already agreed to this change, and the person who asked has not made it yet. */
    public function hasBeenAgreedTo(GuardedChange $change, Admin $asker): bool
    {
        return self::tablesAreReady()
            && ApprovalRequest::query()->where('live_key', ChangeFingerprint::of(change: $change, askerId: (int) $asker->getKey()))->unspent()->exists();
    }

    public static function tablesAreReady(): bool
    {
        return Schema::hasTable('approval_requests') && Schema::hasTable('approval_decisions') && ApprovalAccess::rowsNameTheirChange();
    }

    /** What a person typed as their reason, or nothing: a field that was not text is not a reason. */
    public static function reasonIn(mixed $typed): string
    {
        return is_string($typed) ? mb_substr(trim($typed), 0, self::LONGEST_REASON) : '';
    }

    private function ask(GuardedChange $change, Admin $asker, ?string $reason, string $liveKey): string
    {
        $why = self::reasonIn($reason);

        if ($why === '') {
            return translate('type_why_you_ask_for_this_change_a_second_person_has_to_approve_it');
        }

        try {
            $request = $this->engine->open(
                workflow: $change->action->workflow(),
                subject: $change->subject,
                amount: $change->amount,
                requestedBy: (int) $asker->getKey(),
                requestedByType: ApprovalAccess::ASKED_BY_AN_ADMIN,
                payload: ['operation' => $change->operation] + $change->facts,
                note: $why,
                currency: $change->currency,
                permission: implode(',', $change->permissions),
                country: $change->country,
                liveKey: $liveKey,
                expiresAt: now()->addHours($this->hoursItCounts()),
            );
        } catch (UniqueConstraintViolationException) {
            // The same person sent the same change twice at one moment, and the other of the two opened the request.
            return $this->stillWaiting(reference: (string) ApprovalRequest::query()->where('live_key', $liveKey)->value('reference'));
        }

        return translate('nothing_has_changed_yet_this_change_waits_for_a_second_person') . ' (' . $request?->reference . ')';
    }

    private function spend(ApprovalRequest $request, GuardedChange $change): ?string
    {
        $spent = ApprovalRequest::query()->whereKey($request->getKey())->unspent()->update(['used_at' => now()]);

        if ($spent !== 1) {
            return $this->alreadyUsed(request: $request);
        }

        $this->audit->record(
            action: $change->action->workflow() . '.approval_used',
            subject: $request,
            context: ['reference' => $request->reference, 'operation' => $change->operation, 'reason' => $request->request_note],
            country: $change->country,
        );

        return null;
    }

    /** Whether a request answers for this change no longer: nobody used it in time, or it was used and the moment of a second click is past. */
    private function isOver(ApprovalRequest $request): bool
    {
        return $request->hasLapsed() || ($request->used_at !== null && $request->used_at->diffInSeconds(now(), absolute: true) > self::A_SECOND_CLICK);
    }

    /** Takes the change off a request that is over, so that the same change can be asked for again. The rest of its row stays as it was. */
    private function close(ApprovalRequest $request): void
    {
        ApprovalRequest::query()->whereKey($request->getKey())->update(['live_key' => null]);
    }

    private function stillWaiting(string $reference): string
    {
        return translate('this_change_still_waits_for_a_second_person_and_nothing_has_changed') . ' (' . $reference . ')';
    }

    private function alreadyUsed(ApprovalRequest $request): string
    {
        return translate('this_approval_has_already_been_used_and_nothing_more_has_changed') . ' (' . $request->reference . ')';
    }

    /** How long a request waits to be answered, and how long the answer counts. Less than an hour is read as one hour. */
    private function hoursItCounts(): int
    {
        return max(1, (int) config('gcc.staff.second_approver.hours', 24));
    }
}
