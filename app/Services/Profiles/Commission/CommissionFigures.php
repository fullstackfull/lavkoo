<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine as Line;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What is expected, approved and paid, each apart: what is expected is owed to nobody, and what is approved is not paid yet. */
class CommissionFigures
{
    private const LINES_ON_A_PAGE = 25;

    public function __construct(private readonly CommissionStage $stage, private readonly CommissionLedger $ledger)
    {
    }

    /** While the shop only tries it out, the pages speak of the trial. */
    public function speaksOfATrial(): bool
    {
        return !$this->stage->isReal();
    }

    /** @return Collection<int, array{profile_id: int, company: int, currency: string, expected: float, ready: float, approved: float, paid: float}> one for each person, company and currency */
    public function each(?int $profileId = null): Collection
    {
        $isTrial = $this->speaksOfATrial();
        $of = static fn ($rows) => $rows->when($profileId !== null, static fn ($some) => $some->where('profile_id', $profileId))->groupBy('profile_id', 'legal_entity_id', 'currency')->select('profile_id', 'legal_entity_id', 'currency');
        $lines = $of(Line::query()->toBase()->where('is_trial', $isTrial)->whereIn('status', Line::EXPECTED))
            ->selectRaw("sum(amount - amount_reversed) as expected, sum(case when status = '" . Line::READY . "' then amount - amount_reversed else 0 end) as ready")->get();
        $paid = $isTrial ? collect() : $of(DB::table('profile_ledger_entries')->where('type', ProfileLedgerEntry::PAID))->selectRaw('sum(debit) as paid')->get();
        $owed = $isTrial ? collect() : $this->ledger->standing($profileId);
        $key = static fn (object $row): string => "$row->profile_id:$row->legal_entity_id:$row->currency";
        [$lines, $paid, $owed] = [$lines->keyBy($key), $paid->keyBy($key), $owed->toBase()->keyBy($key)];

        return $lines->union($owed)->sortKeys()->map(static fn (object $row, string $chain): array => [
            'profile_id' => (int) $row->profile_id, 'company' => (int) $row->legal_entity_id, 'currency' => $row->currency,
            'expected' => round((float) $lines->get($chain)?->expected, 4), 'ready' => round((float) $lines->get($chain)?->ready, 4),
            'approved' => (float) $owed->get($chain)?->balance_after, 'paid' => round((float) $paid->get($chain)?->paid, 4),
        ])->values();
    }

    /**
     * What the orders credited since a day earned each person so far: expected, approved and paid alike, without what was taken back or refused.
     *
     * @return Collection<int, array<string, float>> person => currency => amount
     */
    public function earnedOfOrdersSince(Carbon $since): Collection
    {
        return Line::query()->toBase()->where('is_trial', $this->speaksOfATrial())->whereNotIn('status', [Line::REFUSED, Line::NOTHING])
            ->whereIn('order_id', DB::table('profile_order_credits')->where('created_at', '>=', $since)->select('order_id'))
            ->groupBy('profile_id', 'currency')->select('profile_id', 'currency')->selectRaw('sum(amount - amount_reversed) as earned')->get()
            ->groupBy('profile_id')->map(static fn (Collection $sums): array => $sums->mapWithKeys(static fn (object $sum): array => [$sum->currency => round((float) $sum->earned, 4)])->sortKeys()->all());
    }

    /** @return LengthAwarePaginator<int, Line> what a person's figures came from, the newest first, for that person: a product and what is left of it, and no order */
    public function linesOf(int $profileId): LengthAwarePaginator
    {
        return Line::query()->with('product')->where(['profile_id' => $profileId, 'is_trial' => $this->speaksOfATrial()])->where('status', '!=', Line::NOTHING)->latest('id')->paginate(self::LINES_ON_A_PAGE);
    }

    /** @return Collection<int, ProfileStatement> what this person was paid */
    public function paymentsTo(int $profileId): Collection
    {
        return ProfileStatement::query()->where(['profile_id' => $profileId, 'status' => ProfileStatement::PAID])->latest('paid_on')->get();
    }

    /**
     * @param Collection<int, array<string, mixed>> $each {@see each()}
     * @return Collection<string, array{expected: float, ready: float, approved: float, paid: float}> by currency; no two currencies are ever added
     */
    public static function byCurrency(Collection $each): Collection
    {
        return $each->groupBy('currency')->map(static fn (Collection $rows): array => array_map(static fn (string $what): float => round($rows->sum($what), 4), array_combine($of = ['expected', 'ready', 'approved', 'paid'], $of)));
    }
}
