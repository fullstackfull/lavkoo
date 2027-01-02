<?php

namespace App\Services\Payments\Engine\Sellers;

use App\Models\PaymentSellerAppointment;
use App\Services\Approvals\AnotherPerson;
use App\Services\AuditLogger;
use App\Services\Payments\Engine\EngineTables;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Which company was named the seller of a market other than its own (docs/payments/PROGRAM.md, rule 3).
 *
 * Written by one person and in force once a person approved it. Two that would be in force on one day are refused when they are approved, so there is one
 * answer for every day. A revoked one ends from that moment: what was sold stays with the company its order was stamped with.
 */
#[Singleton]
final class SellerAppointments
{
    private const TABLE = 'payment_seller_appointments';

    public function __construct(private readonly EngineTables $tables, private readonly AuditLogger $audit)
    {
    }

    public function companyOf(string $market, ?DateTimeInterface $at = null): ?int
    {
        if (!$this->tables->has(self::TABLE)) {
            return null;
        }

        return PaymentSellerAppointment::query()->where('market', strtoupper($market))->inForceAt($at ?? now())->orderByDesc('starts_at')->first()?->company_id;
    }

    public function write(int $companyId, string $market, DateTimeInterface $from, ?DateTimeInterface $until, string $document, ?int $by, ?string $note = null): PaymentSellerAppointment
    {
        Paper::mustBeWhole(document: $document, from: $from, until: $until);

        $appointment = PaymentSellerAppointment::query()->create([
            'company_id' => $companyId, 'market' => strtoupper($market), 'starts_at' => $from, 'ends_at' => $until,
            'document_reference' => trim($document), 'note' => $note, 'written_by' => $by,
        ]);
        $this->record(action: 'payments.seller_paper_written', paper: $appointment);

        return $appointment;
    }

    /** @throws DomainException where the writer approves it, where it was decided already, or where another company sells there on one of its days */
    public function approve(PaymentSellerAppointment $appointment, int $by): void
    {
        DB::transaction(function () use ($appointment, $by): void {
            $ofTheMarket = PaymentSellerAppointment::query()->where('market', $appointment->market)->orderBy('id')->lockForUpdate()->get();
            $held = $ofTheMarket->firstWhere('id', $appointment->id) ?? throw new DomainException(Paper::DECIDED);
            Paper::mustWaitFor(paper: $held, by: $by);
            $this->refuseTwoAtOnce(appointment: $held, ofTheMarket: $ofTheMarket);
            $held->forceFill(['approved_by' => $by, 'approved_at' => now()])->save();
            $this->record(action: 'payments.seller_paper_approved', paper: $held, more: AnotherPerson::inTheAudit(writtenBy: $held->written_by, approvedBy: $by));
        });
        $appointment->refresh();
    }

    public function revoke(PaymentSellerAppointment $appointment, int $by): void
    {
        $appointment->forceFill(['revoked_by' => $by, 'revoked_at' => now()])->save();
        $this->record(action: 'payments.seller_paper_taken_back', paper: $appointment);
    }

    /** @param iterable<PaymentSellerAppointment> $ofTheMarket */
    private function refuseTwoAtOnce(PaymentSellerAppointment $appointment, iterable $ofTheMarket): void
    {
        $forGood = CarbonImmutable::create(9999);
        foreach ($ofTheMarket as $other) {
            if ($other->id === $appointment->id || $other->approved_at === null || $other->revoked_at !== null) {
                continue;
            }
            if ($other->starts_at < ($appointment->ends_at ?? $forGood) && $appointment->starts_at < ($other->ends_at ?? $forGood)) {
                throw new DomainException('two_sellers_of_one_market_on_one_day');
            }
        }
    }

    /** @param array<string, mixed> $more */
    private function record(string $action, PaymentSellerAppointment $paper, array $more = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'payment_seller_appointment', 'id' => $paper->id],
            after: ['company' => $paper->company_id, 'document' => $paper->document_reference, 'from' => $paper->starts_at?->toDateString(), 'until' => $paper->ends_at?->toDateString(), ...$more],
            country: $paper->market,
        );
    }
}
