<?php

namespace App\Services\Odoo\Channels;

use App\Enums\SalesChannels\ConnectionStatus;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Models\SalesChannelSyncState;
use App\Services\Odoo\Channels\Statements\FeesForTheCosts;
use Illuminate\Support\Collection;

/** Says honestly how the statements of each source come: connected only where a read of its money ended well, and never because the code for it is there. */
final class HowASourceIsReached
{
    public const CONNECTED = 'connected';
    public const READY_TO_BE_TRIED = 'ready_to_be_tried';
    public const BY_FILE = 'by_file';

    private const THE_MONEY = 'finances';

    public function __construct(private readonly FeesForTheCosts $fees)
    {
    }

    /**
     * @param Collection<int, ChannelStatementSource> $sources
     * @return array<int, array{state: string, read_at: ?\Carbon\CarbonInterface, last_until: ?string, statements: int}> by the id of the source; without a statement nothing of it is known
     */
    public function of(Collection $sources): array
    {
        $read = SalesChannelSyncState::query()->whereIn('account_id', $sources->pluck('account_id')->filter())->where('resource', self::THE_MONEY)->pluck('last_success_at', 'account_id');
        $statements = ChannelStatement::query()->inForce()->whereIn('source_id', $sources->pluck('id'))->toBase()
            ->selectRaw('source_id, COUNT(*) AS statements, MAX(period_until) AS last_until')->groupBy('source_id')->get()->keyBy('source_id');

        return $sources->mapWithKeys(fn (ChannelStatementSource $source): array => [$source->id => [
            'state' => match (true) {
                !$this->fees->comeByInterface($source->account) => self::BY_FILE,
                $read->get($source->account_id) !== null && $source->account->connectionStatus() === ConnectionStatus::Ok => self::CONNECTED,
                default => self::READY_TO_BE_TRIED,
            },
            'read_at' => $read->get($source->account_id),
            'last_until' => $statements->get($source->id)?->last_until === null ? null : substr((string) $statements->get($source->id)->last_until, 0, 10),
            'statements' => (int) ($statements->get($source->id)?->statements ?? 0),
        ]])->all();
    }
}
