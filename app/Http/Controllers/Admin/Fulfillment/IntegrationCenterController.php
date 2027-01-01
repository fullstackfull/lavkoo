<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Fulfillment\Support\SafeToast;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Enums\Fulfillment\CitySyncVerdict;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\ProviderApiLog;
use App\Models\ProviderFulfillment;
use App\Models\ProviderSyncState;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FieldMapDefinitions;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use App\Services\Fulfillment\Providers\TorodPoint\TorodInvoiceRoundTrip;
use App\Services\Fulfillment\Providers\TorodPoint\TorodStockConfirmation;
use App\Services\Fulfillment\Readiness\FulfillmentPreflight;
use App\Services\Fulfillment\Readiness\GoLiveItem;
use App\Services\Fulfillment\Readiness\GoLiveOverride;
use App\Services\Fulfillment\Readiness\GoLiveReadiness;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ProviderSettingsForm;
use App\Services\Fulfillment\ProviderSettingsSaver;
use App\Services\Fulfillment\ProviderStorefrontCountry;
use App\Services\Fulfillment\ProviderSyncService;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\FieldMap;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Fulfillment\Verification\EvidenceStore;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The Integration Center: every fulfillment provider's connection, switches, health and operational logs in one place.
 *
 * Each page is about ONE account of a carrier, the one its address names ({@see AccountOfThePage}), and everything it reads, tests, syncs and
 * saves is that account's.
 */
class IntegrationCenterController extends Controller
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ProviderConnectionManager $connections,
        private readonly ProviderSettingsForm $form,
        private readonly FieldMapStore $fieldMaps,
        private readonly FieldMapDefinitions $definitions,
        private readonly ProviderSyncService $sync,
        private readonly CategoryRepositoryInterface $categories,
        private readonly FulfillmentPreflight $preflight,
        private readonly EvidenceStore $evidence,
        private readonly GoLiveReadiness $goLive,
        private readonly ProviderSettingsSaver $saver,
        private readonly TorodInvoiceRoundTrip $invoiceRoundTrip,
        private readonly TorodStockConfirmation $stockConfirmation,
        private readonly StaffCountryScope $staffScope,
    ) {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $restricted = $this->staffScope->restricts();
        $pages = AccountOfThePage::choices(withThePlatformWideOne: !$restricted);

        return view('admin-views.fulfillment.index', [
            'cards' => collect(ProviderCode::cases())->flatMap(fn (ProviderCode $code): array => array_map(
                fn (AccountOfThePage $page): array => $this->card($code, $page),
                $this->listedAccounts(code: $code, pages: $pages, unopenedToo: $restricted),
            )),
            'integrationMode' => $this->connections->mode(),
            'whoShipsIsReady' => app(DecisionRecords::class)->areReady(),
            // An account of OTO may serve several countries, so it is shown where the platform-wide accounts are.
            'oto' => $restricted ? null : OtoPanel::standing(),
            // What the checks count and the log lists is of every account at once, so it is shown to whoever runs the platform and to nobody else.
            'systemChecks' => $restricted ? null : $this->preflight->runtime(request: $request),
        ]);
    }

    public function show(Request $request, string $provider): View
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        $config = $page->configOf($code);
        $account = $config->account();
        $maps = [];
        foreach ($this->definitions->for($code) as $capability => $definition) {
            $stored = $this->fieldMaps->forAccount($account)->get($code, $capability);
            $maps[$capability] = $definition + ['stored' => $stored];
        }
        $home = ProviderStorefrontCountry::ofAccount(country: $config->country, settings: $config->settings());

        return view('admin-views.fulfillment.provider', [
            'card' => $this->card($code, $page),
            'page' => $page,
            'accountChoices' => AccountOfThePage::choices(withThePlatformWideOne: !$this->staffScope->restricts()),
            'yetToBeOpened' => ProviderSettingsSaver::isYetToBeOpened($config),
            'integrationMode' => $this->connections->mode(),
            'goLive' => $this->goLive->report(provider: $code, account: $account),
            'canOverrideGoLive' => $this->isMasterAdmin(),
            'verificationRuns' => $this->evidence->recent($code->value, country: $page->country),
            'latestVerification' => $this->latestVerification($code, $page),
            'code' => $code,
            'config' => $config,
            'secrets' => $config->toDisplayArray()['secrets_configured'],
            'defaults' => $this->registry->defaultSettings($code),
            'maps' => $maps,
            'stockField' => $code === ProviderCode::TorodPoint ? $this->stockField($config) : null,
            'invoiceRoundTrip' => $code === ProviderCode::TorodPoint ? $this->invoiceRoundTripOf($config) : null,
            'webhookUrls' => $this->webhookUrls($code, $config->secret('webhook_secret')),
            'revealedSecret' => session('webhook_secret_once'),
            'recentLogs' => ProviderApiLog::where('provider', $code->value)->madeUnder($config)->latest('id')->limit(15)->get(),
            'statuses' => ['pending', 'confirmed', 'processing', 'out_for_delivery'],
            // The number one company was given by the carrier. Another company has one of its own, and suggesting this one would send its parcels as ours.
            'defaultCompanyId' => $page->isPlatformWide() ? config('fulfillment.providers.' . $code->value . '.default_company_id') : null,
            'homeCountry' => ['code' => $home, 'name' => DestinationCountry::nameOf($home)],
            'settlementCurrencies' => ProviderSettingsForm::settlementCurrencies(),
            'importCategories' => $code === ProviderCode::M5azn ? $this->categories->getListWhere(filters: ['position' => 0], dataLimit: 'all') : collect(),
        ]);
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        $request->validate($this->form->rules($code) + [
            'go_live_override' => ['nullable', 'boolean'],
            'go_live_reason' => ['nullable', 'required_if:go_live_override,1', 'string', 'min:10', 'max:500'],
        ]);

        $current = $page->configOf($code);
        $data = $this->form->extract($code, $request, $current);
        $admission = $this->saver->forAccount($current->account())->save($code, $data, $this->override($request));

        match (true) {
            $admission->wasBlocked() => SafeToast::warning(translate('settings_saved_automatic_sending_not_turned_on'), $this->labels($admission->blocked)),
            ProviderSettingsSaver::isYetToBeOpened($current) => ToastMagic::success(translate('provider_account_opened_switched_off')),
            default => ToastMagic::success(translate('settings_saved_successfully')),
        };

        return redirect()->to($page->url('admin.fulfillment-providers.show', [$code->slug()]));
    }

    public function test(Request $request, string $provider): RedirectResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);

        try {
            $result = $this->registry->adapter($code, $page->of($code))->testConnection();
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());

            return back();
        }

        $result->ok ? SafeToast::success(translate('connection_test_passed'), $result->message) : SafeToast::error(translate('connection_test_failed'), $result->message);

        return back();
    }

    public function rotateSecret(Request $request, string $provider): RedirectResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        if (ProviderSettingsSaver::isYetToBeOpened($page->configOf($code))) {
            return $this->itsFirstSaveComesFirst();
        }
        $secret = $this->connections->forAccount($page->of($code))->rotateWebhookSecret($code);

        ToastMagic::success(translate('webhook_secret_generated_copy_the_urls_now'));

        return redirect()->to($page->url('admin.fulfillment-providers.show', [$code->slug()]))->with('webhook_secret_once', $secret);
    }

    /** @param array<string, mixed> $result */
    private function whatItBrought(array $result): string
    {
        $counts = array_filter($result['stats'] ?? ['total' => $result['count'] ?? 0], 'is_numeric');

        return sideBySide(array_map(static fn (string $name, int|float|string $count): string => translate('sync_count_' . $name) . ': ' . $count, array_keys($counts), $counts));
    }

    private function whyItDidNotRun(string $error): string
    {
        return str_starts_with($error, 'switched_off:') ? translate('this_sync_is_switched_off_in_the_settings_of_this_provider') : $error;
    }

    public function sync(Request $request, string $provider, string $task): RedirectResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        abort_unless(in_array($task, [ProviderSyncService::PRODUCTS, ProviderSyncService::INVENTORY, ProviderSyncService::CITIES], true), 404);

        $result = $this->sync->run($code, [$task], $page->of($code))[$task];
        $ok = (bool) ($result['ok'] ?? false);
        if ($ok && ($result['verdict'] ?? null) === CitySyncVerdict::Partial->value) {
            SafeToast::warning(translate('sync_incomplete'), (string) $result['reason']);

            return back();
        }

        $detail = $ok ? $this->whatItBrought($result) : $this->whyItDidNotRun((string) ($result['error'] ?? ''));
        $ok ? SafeToast::success(translate('sync_completed'), $detail) : SafeToast::warning(translate('sync_did_not_run'), $detail);

        return back();
    }

    /** POST …/field-map/{capability}/sample — a read-only look at what the provider really returns. */
    public function fieldMapSample(Request $request, string $provider, string $capability): JsonResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        abort_unless($this->definitions->has($code, $capability), 404);

        try {
            $adapter = $this->registry->adapter($code, $page->of($code));
            abort_unless(method_exists($adapter, 'sample'), 404);

            return response()->json($adapter->sample($capability));
        } catch (ProviderUnavailableException $exception) {
            return response()->json(['ok' => false, 'error' => RefusalInWords::of($exception->getMessage())], 409);
        }
    }

    /** POST …/field-map/{capability} — save the map; with `verify`, check it against a FRESH sample fetched here. */
    public function fieldMapSave(Request $request, string $provider, string $capability): RedirectResponse
    {
        $code = $this->resolve($provider);
        $page = $this->pageOf($request);
        abort_unless($this->definitions->has($code, $capability), 404);
        if (ProviderSettingsSaver::isYetToBeOpened($page->configOf($code))) {
            return $this->itsFirstSaveComesFirst();
        }
        $account = $page->of($code);
        $definition = $this->definitions->for($code)[$capability];
        $fieldMaps = $this->fieldMaps->forAccount($account);

        $validated = $request->validate([
            'paths' => ['nullable', 'array'],
            'paths.*' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.\-\[\]]*$/'],
            'items_path' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.\-]*$/'],
        ]);

        $paths = array_intersect_key((array) ($validated['paths'] ?? []), array_flip($definition['fields']));
        $confirmedPathsBefore = $this->confirmedPaths($code, $account);
        $fieldMaps->save($code, $capability, $paths, $validated['items_path'] ?? null);
        $this->forgetConfirmationsOfChangedPaths($code, $account, $confirmedPathsBefore);

        if (!$request->boolean('verify')) {
            ToastMagic::success(translate('field_map_saved_not_verified'));

            return back();
        }

        try {
            $sample = $this->registry->adapter($code, $account)->sample($capability);
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());

            return back();
        }

        $items = $sample['ok'] ? FieldMap::extractItems(['data' => $sample['items']], 'data') ?? [] : [];
        $problems = $fieldMaps->verify($code, $capability, $items, $definition['required'], $definition['nullable'] ?? [], strictValues: $definition['strict'] ?? false);
        if ($problems !== []) {
            SafeToast::error(translate('field_map_not_verified'), implode(', ', $problems));

            return back();
        }

        $unfilled = $this->unfilledNullableFields($fieldMaps, $code, $capability, $definition['nullable'] ?? []);
        $unfilled === []
            ? ToastMagic::success(translate('field_map_verified'))
            : SafeToast::warning(translate('field_map_verified_shape_only'), implode(', ', array_map(static fn (string $logical): string => translate('map_field_' . $logical), $unfilled)));

        return back();
    }

    /** POST …/torod-point/invoice-round-trip — a master administrator records that Torod Point returns the invoice number we send, and the evidence. */
    public function confirmInvoiceRoundTrip(Request $request): RedirectResponse
    {
        if (!$this->isMasterAdmin()) {
            throw ValidationException::withMessages(['confirm' => translate('invoice_round_trip_master_admin_only')]);
        }

        $page = $this->pageOf($request);
        if (ProviderSettingsSaver::isYetToBeOpened($page->configOf(ProviderCode::TorodPoint))) {
            return $this->itsFirstSaveComesFirst();
        }

        $validated = $request->validate([
            'confirm' => ['accepted'],
            'evidence' => ['required', 'string', 'min:' . TorodInvoiceRoundTrip::MIN_EVIDENCE_LENGTH, 'max:' . TorodInvoiceRoundTrip::MAX_EVIDENCE_LENGTH],
            'invoice_path' => ['nullable', 'string', 'max:120'],
        ]);

        $invoiceRoundTrip = $this->invoiceRoundTrip->forAccount($page->of(ProviderCode::TorodPoint));
        if ($invoiceRoundTrip->invoicePath() === null) {
            SafeToast::warning(translate('invoice_round_trip_not_confirmed'), translate('invoice_round_trip_needs_invoice_path'));

            return back();
        }

        $admin = auth('admin')->user();
        try {
            $invoiceRoundTrip->confirm(adminId: (int) $admin->id, adminName: (string) $admin->name, evidence: $validated['evidence'], seenPath: (string) ($validated['invoice_path'] ?? ''));
        } catch (InvalidArgumentException) {
            SafeToast::warning(translate('invoice_round_trip_not_confirmed'), translate('invoice_round_trip_check_again'));

            return back()->withInput();
        }
        ToastMagic::success(translate('invoice_round_trip_confirmed'));

        return back();
    }

    public function withdrawInvoiceRoundTrip(Request $request): RedirectResponse
    {
        if (!$this->isMasterAdmin()) {
            throw ValidationException::withMessages(['confirm' => translate('invoice_round_trip_master_admin_only')]);
        }

        $page = $this->pageOf($request);
        if (ProviderSettingsSaver::isYetToBeOpened($page->configOf(ProviderCode::TorodPoint))) {
            return $this->itsFirstSaveComesFirst();
        }

        $this->invoiceRoundTrip->forAccount($page->of(ProviderCode::TorodPoint))->withdraw();
        ToastMagic::success(translate('invoice_round_trip_withdrawn'));

        return back();
    }

    /**
     * The answer to a write about an account nobody has opened. Opening one moves its country's new orders onto it, so it is done by saving its form,
     * which opens it switched off, and never by a secret, a field map or a confirmation that was only meant to be kept with it.
     */
    private function itsFirstSaveComesFirst(): RedirectResponse
    {
        SafeToast::warning(translate('provider_account_not_opened_yet_help'));

        return back();
    }

    /** @return array{invoice: ?string, stock: ?string} the paths the Torod Point confirmations are about (none for any other provider) */
    private function confirmedPaths(ProviderCode $code, ProviderAccount $account): array
    {
        return $code === ProviderCode::TorodPoint
            ? ['invoice' => $this->invoiceRoundTrip->forAccount($account)->configuredPath(), 'stock' => $this->stockConfirmation->forAccount($account)->path()]
            : ['invoice' => null, 'stock' => null];
    }

    /**
     * A confirmation is about one path. When the path is changed the confirmation is removed, so that putting the old path back
     * does not bring back a statement nobody has made again.
     *
     * @param array{invoice: ?string, stock: ?string} $before
     */
    private function forgetConfirmationsOfChangedPaths(ProviderCode $code, ProviderAccount $account, array $before): void
    {
        if ($code === ProviderCode::TorodPoint) {
            $this->invoiceRoundTrip->forAccount($account)->withdrawIfPathChanged($before['invoice']);
            $this->stockConfirmation->forAccount($account)->withdrawIfPathChanged($before['stock']);
        }
    }

    /**
     * The nullable fields of a map that the verification sample did not fill in for every record it looked at.
     *
     * @param list<string> $nullable
     * @return list<string>
     */
    private function unfilledNullableFields(FieldMapStore $fieldMaps, ProviderCode $code, string $capability, array $nullable): array
    {
        $stored = $fieldMaps->get($code, $capability);
        $sampled = (int) ($stored->coverage['sampled'] ?? 0);

        return array_values(array_filter($nullable, static fn (string $logical): bool => ($stored->filledIn($logical) ?? 0) < $sampled));
    }

    /**
     * The accounts of one carrier the hub lists: the platform-wide one and every country's that has been opened. Somebody who works with some
     * countries only is listed theirs before they are opened as well, because this list is their only way to the page that opens one.
     *
     * @param list<AccountOfThePage> $pages the accounts this person may open
     * @return list<AccountOfThePage>
     */
    private function listedAccounts(ProviderCode $code, array $pages, bool $unopenedToo): array
    {
        $opened = $unopenedToo ? [] : $this->connections->countriesWithTheirOwnAccount($code);

        return array_values(array_filter($pages, static fn (AccountOfThePage $page): bool => $unopenedToo || $page->isPlatformWide() || in_array($page->country, $opened, true)));
    }

    /** @return array<string, mixed> */
    private function card(ProviderCode $code, AccountOfThePage $page): array
    {
        $config = $page->configOf($code);
        $account = $config->account();
        $readiness = $this->registry->adapter($code, $account)->readiness();
        $states = RowsOfAnAccount::narrow(ProviderSyncState::where('provider', $code->value), $page->country)->get()->keyBy('capability');
        $byStatus = ShipmentAccounts::narrow(ProviderFulfillment::where('provider', $code->value), $account)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'code' => $code,
            'slug' => $code->slug(),
            'label' => $page->titled($code->label()),
            'page' => $page,
            'role' => config('fulfillment.providers.' . $code->value . '.role'),
            'enabled' => $config->enabled,
            'dispatchEnabled' => $config->bool('dispatch_enabled'),
            'autoDispatch' => $config->bool('auto_dispatch'),
            'dryRun' => $config->bool('dry_run', true),
            'writesBlocked' => !$this->connections->externalWritesEnabled(),
            'goLiveAt' => $config->get('go_live_at'),
            'baseUrl' => $config->baseUrl,
            'companyId' => $config->string('company_id'),
            'readiness' => $readiness,
            'documented' => (array) config('fulfillment.providers.' . $code->value . '.documented'),
            'states' => $states,
            'open' => (int) collect(FulfillmentStatus::activeValues())->sum(static fn (string $status): int => (int) ($byStatus[$status] ?? 0)),
            'held' => (int) ($byStatus[FulfillmentStatus::Held->value] ?? 0),
            'failed' => (int) ($byStatus[FulfillmentStatus::Failed->value] ?? 0),
            'unknown' => (int) ($byStatus[FulfillmentStatus::ReconcilePending->value] ?? 0),
            'lastError' => $states->filter(static fn ($state): bool => $state->last_error !== null)->sortByDesc('last_failure_at')->first(),
            'webhookConfigured' => $config->hasSecret('webhook_secret'),
        ];
    }

    /** @return array<string, mixed>|null the newest run of the read-only checks against this account, whole */
    private function latestVerification(ProviderCode $code, AccountOfThePage $page): ?array
    {
        $latest = $this->evidence->recent($code->value, 1, country: $page->country)[0] ?? null;

        return $latest === null ? null : $this->evidence->find($code->value, $latest['run_id'], country: $page->country);
    }

    /** @return array{path: ?string, stated: bool} */
    private function stockField(ProviderConfig $config): array
    {
        $stockConfirmation = $this->stockConfirmation->forAccount($config->account());

        return ['path' => $stockConfirmation->path(), 'stated' => $stockConfirmation->isStated($config)];
    }

    /** @return array{confirmation: mixed, path: ?string, minEvidence: int, maxEvidence: int} */
    private function invoiceRoundTripOf(ProviderConfig $config): array
    {
        $invoiceRoundTrip = $this->invoiceRoundTrip->forAccount($config->account());

        return [
            'confirmation' => $invoiceRoundTrip->confirmation($config),
            'path' => $invoiceRoundTrip->invoicePath(),
            'minEvidence' => TorodInvoiceRoundTrip::MIN_EVIDENCE_LENGTH,
            'maxEvidence' => TorodInvoiceRoundTrip::MAX_EVIDENCE_LENGTH,
        ];
    }

    /** @return array<string, string> type => URL; the secret is masked unless it was just generated */
    private function webhookUrls(ProviderCode $code, ?string $secret): array
    {
        if ($code !== ProviderCode::TorodPoint || $secret === null) {
            return [];
        }

        $reveal = (string) session('webhook_secret_once', '');
        $shown = $reveal !== '' ? $reveal : '••••••••' . substr($secret, -4);
        $urls = [];
        foreach (['lastmile', 'fulfillment'] as $type) {
            $urls[$type] = url("/api/fulfillment-webhooks/{$code->slug()}/{$shown}/{$type}");
        }

        return $urls;
    }

    /** Going ahead with unmet items is the master admin's decision, and it comes with a reason that is kept. */
    private function override(Request $request): ?GoLiveOverride
    {
        if (!$request->boolean('go_live_override')) {
            return null;
        }
        if (!$this->isMasterAdmin()) {
            throw ValidationException::withMessages(['go_live_override' => translate('go_live_override_master_admin_only')]);
        }

        $admin = auth('admin')->user();

        return new GoLiveOverride(adminId: $admin->id, adminName: (string) $admin->name, reason: trim((string) $request->input('go_live_reason')));
    }

    private function isMasterAdmin(): bool
    {
        return (int) auth('admin')->user()?->admin_role_id === 1;
    }

    /** @param list<GoLiveItem> $items */
    private function labels(array $items): string
    {
        return implode(', ', array_map(static fn (GoLiveItem $item): string => translate($item->labelKey()), $items));
    }

    private function resolve(string $provider): ProviderCode
    {
        return ProviderCode::fromSlug($provider) ?? abort(404);
    }

    private function pageOf(Request $request): AccountOfThePage
    {
        return AccountOfThePage::in($request) ?? abort(404);
    }
}
