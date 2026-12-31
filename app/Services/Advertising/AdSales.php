<?php

namespace App\Services\Advertising;

use App\Models\AdSale;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** The sales a server tells to the houses the shop advertises with: put down when the order is placed, told by the clock, tried again when a house does not answer. */
final class AdSales
{
    private const TRIED_AT_MOST = 5;
    private const DAYS_KEPT = 90;

    /** No house takes a sale that is older. */
    private const DAYS_WORTH_TELLING = 7;

    private const MINUTES_BEFORE_IT_IS_TRIED_AGAIN = 30;
    private const TOLD = 'told';

    public function __construct(private readonly AdKeys $keys, private readonly SalesInFigures $sales)
    {
    }

    /** @param array<string, string|null> $marks */
    public function remember(int $orderId, ?string $market, array $marks): void
    {
        if (Schema::hasTable('ad_sales') && $this->keys->inUse(market: $market) !== []) {
            AdSale::query()->firstOrCreate(['order_id' => $orderId], ['market' => $market, 'marks' => $marks]);
        }
    }

    public function tellThoseThatWait(int $limit): int
    {
        if (!Schema::hasTable('ad_sales')) {
            return 0;
        }
        AdSale::query()->where('created_at', '<', now()->subDays(self::DAYS_KEPT))->delete();

        $told = 0;
        foreach ($this->waiting(limit: $limit) as $waiting) {
            $told += $this->tell(waiting: $waiting) ? 1 : 0;
        }

        return $told;
    }

    /** @return Collection<int, AdSale> */
    private function waiting(int $limit): Collection
    {
        return AdSale::query()->where('status', AdSale::WAITING)
            ->where(static fn ($due) => $due->where('tried', 0)->orWhere('updated_at', '<=', now()->subMinutes(self::MINUTES_BEFORE_IT_IS_TRIED_AGAIN)))
            ->orderBy('id')->limit($limit)->get();
    }

    private function tell(AdSale $waiting): bool
    {
        $sale = $this->sales->of(orderId: $waiting->order_id);
        $houses = $this->keys->inUse(market: $waiting->market);
        if ($sale === null || $houses === [] || $waiting->created_at->lt(now()->subDays(self::DAYS_WORTH_TELLING))) {
            $waiting->update(['status' => AdSale::LEFT_OUT, 'marks' => null]);

            return false;
        }

        $answers = $waiting->answers ?? [];
        foreach ($houses as ['house' => $house, 'number' => $number, 'key' => $key]) {
            if (($answers[$house->type()] ?? null) === self::TOLD) {
                continue;
            }
            try {
                $answer = $house->tell(sale: $sale, marks: $waiting->marks ?? [], at: $waiting->created_at->getTimestamp(), number: $number, key: $key);
                $answers[$house->type()] = $house->hasTakenIt(answer: $answer) ? self::TOLD : (string) $answer->status();
            } catch (ConnectionException) {
                $answers[$house->type()] = 'not_reached';
            }
        }

        $isTold = array_diff($answers, [self::TOLD]) === [];
        $isOver = $isTold || $waiting->tried + 1 >= self::TRIED_AT_MOST;
        $waiting->update([
            'answers' => $answers,
            'tried' => $waiting->tried + 1,
            'status' => $isTold ? AdSale::TOLD : ($isOver ? AdSale::REFUSED : AdSale::WAITING),
            'marks' => $isOver ? null : $waiting->marks,
        ]);

        return $isTold;
    }

    /** @return array{told: int, waiting: int, refused: int} of the last thirty days */
    public function inThirtyDays(): array
    {
        $counted = Schema::hasTable('ad_sales')
            ? AdSale::query()->where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw('status, COUNT(*) AS how_many')->groupBy('status')->pluck('how_many', 'status')
            : collect();

        return ['told' => (int) $counted->get(AdSale::TOLD), 'waiting' => (int) $counted->get(AdSale::WAITING), 'refused' => (int) $counted->get(AdSale::REFUSED)];
    }
}
