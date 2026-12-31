<?php

namespace App\Services\Catalog\Works;

use App\Jobs\GoOnWithAProductWork;
use App\Models\ProductPriceChange;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\AuditLogger;
use App\Services\Marketplace\PriceChangeRecorder;
use App\Support\WorkForTheClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Carries a work on many products through, a few seconds at a time and each line once.
 *
 * Where a worker runs, it is a job. Where none does, the page of the work asks for the next piece until nothing is left, and the task of every minute
 * goes on with what was left standing when the page was closed. All three may come at the same time: one of them works, the others are told how far it is.
 */
final class ProductWorks
{
    private const LINES_AT_A_TIME = 50;

    private const KINDS = [
        ProductWork::PRICE => WorkOnPrices::class,
        ProductWork::STOCK => WorkOnStock::class,
        ProductWork::SHEET => WorkOnASheet::class,
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly AskerOfAWork $asker)
    {
    }

    public static function areKept(): bool
    {
        return Schema::hasTable('product_works');
    }

    /**
     * @param array<string, mixed> $settings
     * @param iterable<array<string, mixed>> $lines
     * @param array{admin_id?: ?int, seller_id?: ?int, by_name?: ?string} $by
     */
    public function start(string $kind, array $settings, iterable $lines, array $by, string $state = ProductWork::WAITING): ProductWork
    {
        $work = DB::transaction(static function () use ($kind, $settings, $lines, $by, $state): ProductWork {
            $work = ProductWork::create(['kind' => $kind, 'settings' => $settings, 'state' => $state] + $by);
            $total = 0;
            foreach (collect($lines)->chunk(500) as $chunk) {
                DB::table('product_work_lines')->insert($chunk->map(static fn (array $line): array => [
                    'product_work_id' => $work->id,
                    'product_id' => $line['product_id'] ?? null,
                    'line' => $line['line'] ?? null,
                    'name' => isset($line['name']) ? mb_substr((string) $line['name'], 0, 191) : null,
                    'asked' => isset($line['asked']) ? json_encode($line['asked']) : null,
                    'change' => isset($line['change']) ? json_encode($line['change']) : null,
                    'reason' => $line['reason'] ?? null,
                    'state' => isset($line['reason']) ? ProductWorkLine::REFUSED : ProductWorkLine::WAITING,
                    'created_at' => now(), 'updated_at' => now(),
                ])->values()->all());
                $total += $chunk->count();
            }
            $work->forceFill(['total' => $total, 'refused' => $work->lines()->where('state', ProductWorkLine::REFUSED)->count()])->save();

            return $work;
        });

        if ($state === ProductWork::WAITING) {
            $this->isBegun(work: $work);
        }

        return $work;
    }

    /** What was only looked at is done now. */
    public function begin(ProductWork $work): bool
    {
        $isBegun = ProductWork::whereKey($work->id)->where('state', ProductWork::SEEN)->update(['state' => ProductWork::WAITING, 'settings' => $this->settingsAsPressed(work: $work), 'updated_at' => now()]) === 1;
        if ($isBegun) {
            $this->isBegun(work: $work->refresh());
        }

        return $isBegun;
    }

    public function takeBack(ProductWork $work): bool
    {
        $isTaken = $work->canBeTakenBack() && ProductWork::whereKey($work->id)->where('state', ProductWork::FINISHED)
            ->update(['state' => ProductWork::TAKING_BACK, 'settings' => $this->settingsAsPressed(work: $work), 'finished_at' => null, 'updated_at' => now()]) === 1;
        if ($isTaken) {
            $this->audit->record(action: 'product.many_taken_back', subject: $work, context: ['kind' => $work->kind, 'products' => $work->done]);
            $this->giveToAWorker(work: $work->refresh());
        }

        return $isTaken;
    }

    /** Works for as many seconds as it is given, and says how the work stands then. */
    public function goOn(ProductWork $work, int $seconds = 8): ProductWork
    {
        $work->refresh();
        if (!$work->isOpen()) {
            return $work;
        }

        $lock = Cache::lock('product-work-' . $work->id, $seconds + 120);
        if (!$lock->get()) {
            return $work;
        }

        try {
            if ($work->state === ProductWork::WAITING) {
                $work->forceFill(['state' => ProductWork::WORKING])->save();
            }
            $until = microtime(true) + $seconds;
            PriceChangeRecorder::attributeTo(
                source: $work->kind === ProductWork::SHEET ? ProductPriceChange::SOURCE_IMPORT : ProductPriceChange::SOURCE_BULK_JOB,
                reason: trim('#' . $work->id . ' ' . $work->by_name),
                work: function () use ($work, $until): void {
                    do {
                        $isMore = $this->somePieces(work: $work, until: $until);
                    } while ($isMore && microtime(true) < $until);
                },
            );
            $this->count(work: $work);
        } finally {
            $lock->release();
        }

        return $work;
    }

    /** What nobody goes on with any more: the task of every minute asks for it. */
    public function goOnWithWhatWasLeft(int $seconds = 40): void
    {
        if (!self::areKept()) {
            return;
        }

        $until = microtime(true) + $seconds;
        $left = ProductWork::whereIn('state', ProductWork::OPEN)->where('updated_at', '<=', now()->subMinute())->orderBy('id')->limit(20)->get();
        foreach ($left as $work) {
            while ($work->isOpen() && microtime(true) < $until) {
                $before = $work->done + $work->refused;
                $this->goOn(work: $work, seconds: 10);
                if ($work->isOpen() && $before === $work->done + $work->refused) {
                    break;
                }
            }
        }
    }

    private function somePieces(ProductWork $work, float $until): bool
    {
        $isBack = $work->state === ProductWork::TAKING_BACK;
        $from = $isBack ? ProductWorkLine::DONE : ProductWorkLine::WAITING;
        $lines = ProductWorkLine::where('product_work_id', $work->id)->where('state', $from)->orderBy('id')->limit(self::LINES_AT_A_TIME)->get(['id', 'product_id']);
        if ($lines->isEmpty()) {
            return false;
        }

        $asker = $this->asker->of(work: $work);
        $why = $this->asker->whyItStops(work: $work, asker: $asker);
        if ($why !== null) {
            $this->leave(work: $work, from: $from, why: $why);
            $work->forceFill(['settings' => [ProductWork::STOPPED_BECAUSE => $why] + $work->settings])->save();

            return false;
        }
        $others = $this->asker->linesOfOtherCountries(work: $work, asker: $asker, lines: $lines);
        if ($others !== []) {
            $this->leave(work: $work, from: $from, why: AskerOfAWork::OTHER_COUNTRY, lineIds: $others);
        }

        $kind = app(self::KINDS[$work->kind]);
        foreach (array_diff($lines->modelKeys(), $others) as $id) {
            try {
                DB::transaction(static function () use ($work, $id, $from, $isBack, $kind): void {
                    $line = ProductWorkLine::whereKey($id)->where('state', $from)->lockForUpdate()->first();
                    if (!$line) {
                        return;
                    }
                    $answer = $isBack ? $kind->takeBack(work: $work, line: $line) : $kind->do(work: $work, line: $line);
                    $line->fill([
                        'state' => match (true) {
                            $answer['ok'] => $isBack ? ProductWorkLine::TAKEN_BACK : ProductWorkLine::DONE,
                            default => $isBack ? ProductWorkLine::KEPT : ProductWorkLine::REFUSED,
                        },
                        'reason' => $answer['ok'] ? null : ($answer['reason'] ?? 'bulk_reason_unexpected_error'),
                    ] + ($isBack ? [] : ['change' => $answer['change'] ?? null, 'product_id' => $answer['product_id'] ?? $line->product_id]))->save();
                });
            } catch (Throwable $failure) {
                report($failure);
                ProductWorkLine::whereKey($id)->update(['state' => $isBack ? ProductWorkLine::KEPT : ProductWorkLine::REFUSED, 'reason' => 'bulk_reason_unexpected_error']);
            }
            if (microtime(true) >= $until) {
                break;
            }
        }

        return true;
    }

    /**
     * Writes down why lines are not done, or why they are not taken back and stay changed.
     *
     * @param list<int>|null $lineIds null for all that are left
     */
    private function leave(ProductWork $work, string $from, string $why, ?array $lineIds = null): void
    {
        ProductWorkLine::where('product_work_id', $work->id)->where('state', $from)->when($lineIds !== null, static fn (Builder $lines) => $lines->whereKey($lineIds))
            ->update($from === ProductWorkLine::DONE ? ['state' => ProductWorkLine::KEPT, 'reason' => $why] : ['state' => ProductWorkLine::REFUSED, 'reason' => $why, 'change' => null]);
    }

    /** The settings with whoever presses the button now, whose rights the work is done under from here on. */
    private function settingsAsPressed(ProductWork $work): string
    {
        $isOfTheShop = $work->admin_id !== null && auth('admin')->check();

        return json_encode(($isOfTheShop ? [AskerOfAWork::PRESSED_BY => auth('admin')->id()] : []) + Arr::except($work->settings, ProductWork::STOPPED_BECAUSE));
    }

    private function count(ProductWork $work): void
    {
        $counts = ProductWorkLine::where('product_work_id', $work->id)->groupBy('state')->selectRaw('state, count(*) as lines_of_it')->pluck('lines_of_it', 'state');
        $isBack = $work->state === ProductWork::TAKING_BACK;
        $isLeft = ($counts[$isBack ? ProductWorkLine::DONE : ProductWorkLine::WAITING] ?? 0) > 0;

        $work->forceFill([
            'done' => ($counts[ProductWorkLine::DONE] ?? 0) + ($counts[ProductWorkLine::TAKEN_BACK] ?? 0) + ($counts[ProductWorkLine::KEPT] ?? 0),
            'refused' => $counts[ProductWorkLine::REFUSED] ?? 0,
            'updated_at' => now(),
        ] + ($isLeft ? [] : ['state' => $isBack ? ProductWork::TAKEN_BACK : ProductWork::FINISHED, 'finished_at' => now()]))->save();

        if (!$isLeft) {
            cacheRemoveByType(type: 'products');
        }
    }

    private function isBegun(ProductWork $work): void
    {
        $this->audit->record(action: 'product.many_changed', subject: $work, context: ['kind' => $work->kind, 'products' => $work->total] + Arr::except($work->settings, ['columns', 'shop_id', AskerOfAWork::PRESSED_BY]));
        $this->giveToAWorker(work: $work);
    }

    private function giveToAWorker(ProductWork $work): void
    {
        if (!WorkForTheClock::hasNoWorker()) {
            GoOnWithAProductWork::dispatch($work->id)->afterCommit();
        }
    }
}
