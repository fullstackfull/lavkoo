<?php

namespace App\Services\Odoo\Documents\Desk;

use App\Enums\Odoo\DocumentState;
use App\Models\OdooDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What a person sees of the documents: how many stand where, what holds the rest back, and the documents themselves. It changes nothing. */
class DocumentDesk
{
    private const A_PAGE = 30;
    private const TABLE = 'odoo_documents';

    public function stands(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** @return array<string, int> every state with its number, zero included */
    public function counts(): array
    {
        $found = OdooDocument::query()->toBase()->selectRaw('state, count(*) as documents')->groupBy('state')->pluck('documents', 'state');

        return collect(DocumentState::cases())->mapWithKeys(static fn (DocumentState $state): array => [$state->value => (int) ($found[$state->value] ?? 0)])->all();
    }

    /** @return Collection<string, int> each reason with how many documents it holds, the largest first */
    public function reasons(): Collection
    {
        return OdooDocument::query()->toBase()->whereNotNull('reason')->selectRaw('reason, count(*) as documents')->groupBy('reason')
            ->orderByDesc('documents')->orderBy('reason')->pluck('documents', 'reason')->map(static fn (mixed $documents): int => (int) $documents);
    }

    /** @return LengthAwarePaginator<OdooDocument> those a person is owed an answer on come first, however old */
    public function documents(?DocumentState $state, ?string $reason, ?int $orderId): LengthAwarePaginator
    {
        return OdooDocument::query()
            ->when($state !== null, static fn ($query) => $query->where('state', $state))
            ->when($reason !== null, static fn ($query) => $query->where('reason', $reason))
            ->when($orderId !== null, static fn ($query) => $query->where('order_id', $orderId))
            ->orderByRaw('case when reason is null then 1 else 0 end')
            ->orderByDesc('id')
            ->paginate(self::A_PAGE)
            ->withQueryString();
    }
}
