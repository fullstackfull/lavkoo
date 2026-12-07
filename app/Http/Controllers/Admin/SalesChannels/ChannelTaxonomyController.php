<?php

namespace App\Http\Controllers\Admin\SalesChannels;

use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMappings;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * The taxonomy map: what one of our categories, brands or product types is called on a channel, in one market (H2-08, H2-09, H2-10).
 *
 * {@see ChannelTaxonomyMap} has read these answers since the table was added and NOTHING could write one, so the table shipped empty and
 * had to stay empty: the connector went on looking a brand up by name for every listing, and a product type stayed a free-text field
 * typed again per draft. The three criteria name an operator's mapping screen as the last engineering thing they need, and this is it.
 *
 * Recording a mapping changes NOTHING on its own. `gcc.sales_channels.taxonomy_mapping.enabled` is what makes the reader answer, and it
 * ships off, so an operator fills the table while every connector still behaves exactly as it does today and the owner turns the reading on
 * once the mapping is complete. The page says which of the two states it is in, because a screen whose rows are not being read has to say
 * so.
 *
 * The market is a configured storefront or "every market", never free text: a row naming a country this platform does not serve would be a
 * row the reader can never match. The channel is one of the connectable ones for the same reason.
 */
class ChannelTaxonomyController extends Controller
{
    /** The columns the audit trail keeps for a recorded mapping. `recorded_by` is the actor, which the trail records of its own accord. */
    private const AUDITED = ['channel', 'market', 'kind', 'local_id', 'remote_id', 'remote_label'];

    public function __construct(
        private readonly ChannelTaxonomyMappings $mappings,
        private readonly ChannelTaxonomyMap $map,
        private readonly AuditLogger $audit,
    ) {
        // The same scope every other write of this module carries (GCC-14c, slice 6): a mapping names the market it is for, and only an
        // employee of that market may record or forget it. A mapping that names NO market says what every market's listings are sent as,
        // so a restricted employee may not write one at all -- the rule `StaffIntegrationRoutes` gives a routing rule that names neither
        // a product nor a country. Inert while the scope switch is off, which is every installation today.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $channel = $request->string('channel')->toString();
        $kind = $request->string('kind')->toString();

        return view('admin-views.sales-channels.taxonomy', [
            'rows' => $this->mappings->recorded(
                channel: in_array($channel, $this->channelValues(), true) ? $channel : null,
                kind: in_array($kind, ChannelTaxonomyMap::KINDS, true) ? $kind : null,
            ),
            'filters' => ['channel' => $channel, 'kind' => $kind],
            'channels' => SalesChannel::connectable(),
            'kinds' => ChannelTaxonomyMap::KINDS,
            'markets' => StorefrontResolver::fromConfig()->configuredCountries(),
            'everyMarket' => ChannelTaxonomyMap::EVERY_MARKET,
            'isRead' => $this->map->isEnabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'channel' => ['required', 'string', 'in:' . implode(',', $this->channelValues())],
            'kind' => ['required', 'string', 'in:' . implode(',', ChannelTaxonomyMap::KINDS)],
            // Blank is every market, which is why this is nullable rather than required: a shop whose taxonomy is the same everywhere
            // records one row per channel instead of one per market.
            'market' => ['nullable', 'string', 'in:' . implode(',', StorefrontResolver::fromConfig()->configuredCountries())],
            'local_id' => ['required', 'string', 'max:64'],
            'remote_id' => ['required', 'string', 'max:191'],
            'remote_label' => ['nullable', 'string', 'max:191'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.sales-channels.taxonomy.index')->withErrors($validator, 'taxonomy')->withInput();
        }

        $recorded = $validator->validated();
        $written = $this->mappings->record(
            channel: $recorded['channel'],
            market: $recorded['market'] ?? null,
            kind: $recorded['kind'],
            localId: $recorded['local_id'],
            remoteId: $recorded['remote_id'],
            remoteLabel: $recorded['remote_label'] ?? null,
            recordedBy: auth('admin')->id(),
        );

        if (!$written) {
            ToastMagic::error(translate('channel_taxonomy_mapping_not_recorded'));

            return redirect()->route('admin.sales-channels.taxonomy.index');
        }

        $this->audit->record(
            action: 'sales_channel.taxonomy_mapping_recorded',
            after: array_intersect_key($recorded, array_flip(self::AUDITED)),
            context: ['by' => auth('admin')->id()],
        );
        ToastMagic::success(translate('channel_taxonomy_mapping_recorded'));

        return redirect()->route('admin.sales-channels.taxonomy.index');
    }

    public function forget(int $mapping): RedirectResponse
    {
        $before = $this->mappings->find($mapping);

        if ($before === null || !$this->mappings->forget($mapping)) {
            ToastMagic::error(translate('channel_taxonomy_mapping_not_found'));

            return redirect()->route('admin.sales-channels.taxonomy.index');
        }

        $this->audit->record(
            action: 'sales_channel.taxonomy_mapping_forgotten',
            before: array_intersect_key((array) $before, array_flip(self::AUDITED)),
            context: ['by' => auth('admin')->id()],
        );
        ToastMagic::success(translate('channel_taxonomy_mapping_forgotten'));

        return redirect()->route('admin.sales-channels.taxonomy.index');
    }

    /** @return list<string> */
    private function channelValues(): array
    {
        return array_map(static fn (SalesChannel $channel): string => $channel->value, SalesChannel::connectable());
    }
}
