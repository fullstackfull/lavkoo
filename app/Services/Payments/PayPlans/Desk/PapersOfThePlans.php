<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Models\PayPlanPaper;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Collection;

/** The tables a provider confirmed in writing: written by one person, approved by another, taken back at once by either. */
final readonly class PapersOfThePlans
{
    public function __construct(private PayPlanPaper $papers, private AuditLogger $audit)
    {
    }

    /** @return Collection<int, PayPlanPaper> the newest first, without those that were taken back */
    public function of(string $gateway, string $market): Collection
    {
        return $this->papers->newQuery()->where(['gateway' => $gateway, 'market' => $market])->whereNull('revoked_at')->orderByDesc('id')->get();
    }

    public function find(int $id): PayPlanPaper
    {
        return $this->papers->newQuery()->findOrFail($id);
    }

    /** @param array<string, mixed> $says */
    public function write(array $says, int $adminId): PayPlanPaper
    {
        $paper = $this->papers->newQuery()->create([...$says, 'written_by' => $adminId]);
        $this->record(action: 'payments.pay_plan_paper_written', paper: $paper);

        return $paper;
    }

    /** @throws DomainException with a translation key */
    public function approve(PayPlanPaper $paper, int $adminId): void
    {
        if ($paper->written_by === $adminId) {
            throw new DomainException('another_person_approves_what_you_wrote');
        }
        if ($paper->approved_at !== null || $paper->revoked_at !== null) {
            throw new DomainException('this_paper_was_decided_already');
        }

        $paper->forceFill(['approved_by' => $adminId, 'approved_at' => now()])->save();
        $this->record(action: 'payments.pay_plan_paper_approved', paper: $paper);
    }

    public function revoke(PayPlanPaper $paper): void
    {
        if ($paper->revoked_at === null) {
            $paper->forceFill(['revoked_at' => now()])->save();
            $this->record(action: 'payments.pay_plan_paper_taken_back', paper: $paper);
        }
    }

    private function record(string $action, PayPlanPaper $paper): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'pay_plan_paper', 'id' => $paper->id],
            after: [
                'gateway' => $paper->gateway, 'currency' => $paper->currency, 'payments' => $paper->payments, 'fees' => $paper->fees, 'source' => $paper->source,
                'from' => $paper->valid_from?->toDateString(), 'until' => $paper->valid_until?->toDateString(),
            ],
            country: $paper->market,
        );
    }
}
