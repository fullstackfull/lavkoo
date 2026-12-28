<?php

namespace App\Services\SellerCenter;

use App\Models\SellerInsight;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What needs a hand, put together by what it is about: fourteen late orders are one matter with fourteen orders in it, not fourteen matters.
 *
 * The number of a pile is counted over everything that is open; of the rows themselves only the first few are read, the worst before the others.
 */
final class IssuePiles
{
    /** How many of a pile are laid out before the rest is asked for on a page of its own. */
    public const LAID_OUT = 12;

    private const READ = 400;

    /**
     * @param  Builder  $issues  open issues in the order the list has: the worst first, then the nearest promise
     * @return list<array{title: string, category: string, severity: string, count: int, pressing: int, due: ?\Illuminate\Support\Carbon, seen: ?\Illuminate\Support\Carbon, issues: Collection<int, SellerInsight>, together: array{label: string, href: ?string}}>
     */
    public function of(Builder $issues): array
    {
        $counts = $issues->clone()->reorder()->toBase()->selectRaw('title, severity, COUNT(*) as number')->groupBy('title', 'severity')->get()->groupBy('title');
        $read = $issues->clone()->limit(self::READ)->get()->groupBy('title');

        return $read
            ->map(function (Collection $pile, string $title) use ($counts): array {
                $worst = $pile->first();
                $count = (int) $counts[$title]->sum('number');

                return [
                    'title' => $title,
                    'category' => $worst->category,
                    'severity' => $worst->severity,
                    'count' => $count,
                    'pressing' => (int) $counts[$title]->where('severity', SellerInsight::SEVERITY_CRITICAL)->sum('number'),
                    'due' => $pile->pluck('due_at')->filter()->min(),
                    'seen' => $pile->pluck('first_detected_at')->filter()->min(),
                    'issues' => $pile->take(self::LAID_OUT)->values(),
                    'together' => $this->together(title: $title, pile: $pile, isWhole: $pile->count() === $count),
                ];
            })
            ->sort(fn (array $one, array $other): int => $this->weight($one) <=> $this->weight($other))
            ->values()
            ->all();
    }

    /** The one step for all of a pile: the list that shows exactly these orders or products, or the letters themselves. */
    private function together(string $title, Collection $pile, bool $isWhole): array
    {
        $first = $pile->first();
        if ($pile->count() === 1 && $isWhole) {
            return IssueAction::resolve($first->action_key, $first->action_params);
        }

        $idsOf = static fn (string $key): array => $pile->map(static fn (SellerInsight $issue): mixed => $issue->action_params[$key] ?? null)->filter()->unique()->values()->all();

        $way = $isWhole ? match ($first->action_key) {
            'open_order' => IssueAction::resolve('open_orders', ['order_ids' => $idsOf('order_id')]),
            'open_product' => ['label' => translate('fix_products'), 'href' => Shell::route('seller.products.index', ['ids' => implode(',', $idsOf('product_id'))])],
            'open_refund' => ['label' => translate('answer_returns')] + IssueAction::resolve('open_refund'),
            default => null,
        } : null;

        return $way ?? ['label' => translate('show_all_of_them'), 'href' => Shell::route('seller.issues.index', ['kind' => $title])];
    }

    /** @return list<int> */
    private function weight(array $pile): array
    {
        return [SellerInsight::SEVERITY_ORDER[$pile['severity']] ?? 99, -$pile['pressing'], $pile['due']?->getTimestamp() ?? PHP_INT_MAX, -$pile['count']];
    }
}
