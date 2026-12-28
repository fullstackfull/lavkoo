<?php

namespace App\Http\Controllers\Admin\SalesChannels;

use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\SalesChannelAccount;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Listings\ChannelProductTypeList;
use App\Services\SalesChannels\Listings\ChannelProductTypes;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMappings;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
        private readonly ChannelProductTypes $productTypes,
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

        $typeLists = $this->typeLists();
        $rows = $this->mappings->recorded(
            channel: in_array($channel, $this->channelValues(), true) ? $channel : null,
            kind: in_array($kind, ChannelTaxonomyMap::KINDS, true) ? $kind : null,
        );

        return view('admin-views.sales-channels.taxonomy', [
            'rows' => $rows,
            'ourNames' => $this->ourNames(rows: $rows),
            'filters' => ['channel' => $channel, 'kind' => $kind],
            'channels' => SalesChannel::connectable(),
            'kinds' => ChannelTaxonomyMap::KINDS,
            'markets' => StorefrontResolver::fromConfig()->configuredCountries(),
            'everyMarket' => ChannelTaxonomyMap::EVERY_MARKET,
            'isRead' => $this->map->isEnabled(),
            'typeLists' => $typeLists,
            'typeChoices' => $this->typeChoices($typeLists),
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
            // One of the store's own: an id that names nothing is a row no product could ever be matched to.
            'local_id' => ['required', 'string', 'max:64', Rule::exists($request->input('kind') === ChannelTaxonomyMap::BRAND ? 'brands' : 'categories', 'id')],
            // The type is chosen from the channel's list once one was read; a brand, and a type while none was read, is typed.
            'remote_type' => ['nullable', 'string', 'max:191'],
            'remote_id' => [$request->input('kind') === ChannelTaxonomyMap::BRAND ? 'required' : 'required_without:remote_type', 'nullable', 'string', 'max:191'],
            'remote_label' => ['nullable', 'string', 'max:191'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.sales-channels.taxonomy.index')->withErrors($validator, 'taxonomy')->withInput();
        }

        $recorded = $validator->validated();
        if ($recorded['kind'] === ChannelTaxonomyMap::PRODUCT_TYPE) {
            $recorded['remote_id'] = trim((string) (($recorded['remote_type'] ?? null) ?: ($recorded['remote_id'] ?? '')));
            $lists = $this->productTypes->ofMarket(channel: $recorded['channel'], market: $recorded['market'] ?? null);
            $named = array_values(array_filter($lists, static fn (ChannelProductTypeList $list): bool => $list->has($recorded['remote_id'])));

            if ($lists !== [] && $named === []) {
                return redirect()->route('admin.sales-channels.taxonomy.index')->withErrors(['remote_id' => translate('listing_product_type_not_on_the_channels_list')], 'taxonomy')->withInput();
            }
            $recorded['remote_label'] = ($recorded['remote_label'] ?? null) ?: ($named === [] ? null : mb_substr($named[0]->types[$recorded['remote_id']], 0, 191));
        }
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

    /**
     * What our side of each recorded thread is called: a brand's name for a brand, a category's for a product type.
     *
     * @param Collection<int, object{kind: string, local_id: string}> $rows
     * @return array<string, array<int|string, string>>
     */
    private function ourNames(Collection $rows): array
    {
        $idsOf = static fn (string $kind): Collection => $rows->where('kind', $kind)->pluck('local_id')->unique()->values();

        return [
            ChannelTaxonomyMap::BRAND => DB::table('brands')->whereIn('id', $idsOf(ChannelTaxonomyMap::BRAND))->pluck('name', 'id')->all(),
            ChannelTaxonomyMap::PRODUCT_TYPE => DB::table('categories')->whereIn('id', $idsOf(ChannelTaxonomyMap::PRODUCT_TYPE))->pluck('name', 'id')->all(),
        ];
    }

    /**
     * The accounts whose channel can be asked for its product types, each with the list read last or none. Nothing while the reading is off.
     *
     * @return list<array{account: SalesChannelAccount, list: ?ChannelProductTypeList}>
     */
    private function typeLists(): array
    {
        if (!$this->map->isEnabled()) {
            return [];
        }

        return SalesChannelAccount::query()->whereIn('channel', $this->channelValues())->orderBy('channel')->orderBy('id')->get()
            ->filter(fn (SalesChannelAccount $account): bool => $this->productTypes->canBeRead($account))
            ->map(fn (SalesChannelAccount $account): array => ['account' => $account, 'list' => $this->productTypes->ofAccount($account)])
            ->values()
            ->all();
    }

    /**
     * The types to choose one from, by the names of the accounts that have them. Accounts with one and the same list share a group: a channel's list runs to thousands.
     *
     * @param list<array{account: SalesChannelAccount, list: ?ChannelProductTypeList}> $typeLists
     * @return array<string, array<int|string, string>>
     */
    private function typeChoices(array $typeLists): array
    {
        return collect($typeLists)
            ->filter(static fn (array $row): bool => $row['list'] !== null)
            ->groupBy(static fn (array $row): string => $row['account']->channel . ':' . md5(serialize($row['list']->types)))
            ->mapWithKeys(static fn ($rows): array => [$rows->pluck('account.name')->implode(', ') => $rows->first()['list']->types])
            ->all();
    }

    /** @return list<string> */
    private function channelValues(): array
    {
        return array_map(static fn (SalesChannel $channel): string => $channel->value, SalesChannel::connectable());
    }
}
