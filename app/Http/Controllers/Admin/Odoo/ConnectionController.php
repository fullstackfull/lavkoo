<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\Odoo\OdooConnection;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Engine\Centre;
use App\Services\Odoo\Engine\Connections;
use App\Services\Odoo\Engine\DatabaseIdentity;
use App\Services\Odoo\Engine\Discovery;
use App\Services\Odoo\Engine\Notices;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\ScopeSettings;
use App\Services\Odoo\Engine\Trail;
use App\Services\Odoo\Engine\Words;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** One account with one Odoo, step by step: where it is, what it turned out to be, and which streams of the shop run over it. */
class ConnectionController extends Controller
{
    public function __construct(
        private readonly Connections $connections,
        private readonly Centre $centre,
        private readonly Discovery $discovery,
        private readonly DatabaseIdentity $identity,
        private readonly Notices $notices,
        private readonly ScopeSettings $settings,
        private readonly ChannelCredentialStore $credentials,
        private readonly Trail $trail,
    ) {
    }

    public function create(): View
    {
        return view('admin-views.odoo.engine.connection', ['account' => null, 'known' => null, 'isOurs' => true, 'hasKey' => false, 'mayWrite' => false, 'streams' => [], 'markets' => [], 'companies' => [], 'channels' => []]);
    }

    public function show(int $account): View
    {
        $account = $this->connections->find($account);

        return view('admin-views.odoo.engine.connection', [
            'account' => $account,
            'known' => OdooConnection::query()->with('database')->where('account_id', $account->id)->first(),
            'isOurs' => Connections::isOurs($account),
            'hasKey' => trim((string) $this->credentials->get($account)->secret('api_key')) !== '',
            'mayWrite' => !empty($account->capability_approvals[ChannelOperations::SCOPE_ODOO_BUSINESS]),
            'streams' => $this->centre->streams(accountId: $account->id),
            'markets' => $this->centre->markets(),
            'companies' => $this->centre->companies(),
            'channels' => SalesChannel::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asked = $this->asked($request, keyIs: 'required');
        $account = $this->connections->add(name: $asked['name'], settings: $asked, key: $asked['api_key'], adminId: $this->admin());
        SafeToast::success(translate('odoo_connection_saved'), translate('odoo_now_look_at_it'));

        return redirect()->route('admin.accounting.odoo.shops.connections.show', $account->id);
    }

    public function update(Request $request, int $account): RedirectResponse
    {
        $account = $this->connections->find($account);
        // The connection of the books is changed on its own page, by whoever answers for the books.
        abort_unless(Connections::isOurs($account), 404);
        $asked = $this->asked($request, keyIs: 'nullable');
        $this->connections->change(account: $account, name: $asked['name'], settings: $asked, key: $asked['api_key'] ?? null, adminId: $this->admin());
        SafeToast::success(translate('odoo_connection_saved'), translate('odoo_now_look_at_it'));

        return back();
    }

    public function look(int $account): RedirectResponse
    {
        $account = $this->connections->find($account);
        try {
            $this->discovery->look($account->id);
        } catch (OdooStoppedHere $stopped) {
            return $this->refused($stopped);
        }
        $this->trail->write('connection_looked_at', $account->name, adminId: $this->admin());
        SafeToast::success(translate('odoo_it_answered'));

        return back();
    }

    public function acceptAnother(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'max:190']]);
        $account = $this->connections->find($account);
        try {
            $this->identity->acceptAnother($account->id);
        } catch (OdooStoppedHere $stopped) {
            return $this->refused($stopped);
        }
        $this->trail->write('another_database_accepted', $account->name, adminId: $this->admin(), reason: $asked['reason']);
        SafeToast::success(translate('saved'));

        return back();
    }

    public function letWrite(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate(['may_write' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:190']]);
        $account = $this->connections->find($account);
        try {
            $this->connections->letWrite(account: $account, mayWrite: (bool) $asked['may_write'], adminId: $this->admin(), reason: $asked['reason']);
        } catch (OdooStoppedHere $stopped) {
            return $this->refused($stopped);
        }
        SafeToast::success(translate('saved'));

        return back();
    }

    public function openNotices(int $account): RedirectResponse
    {
        $key = $this->notices->open(accountId: $this->connections->find($account)->id, adminId: $this->admin());

        return back()->with('odoo_notice_address', route('odoo.notices.receive', $key));
    }

    public function closeNotices(int $account): RedirectResponse
    {
        $this->notices->close(accountId: $this->connections->find($account)->id, adminId: $this->admin());
        SafeToast::success(translate('saved'));

        return back();
    }

    public function destroy(int $account): RedirectResponse
    {
        if (!$this->connections->remove(account: $this->connections->find($account), adminId: $this->admin())) {
            SafeToast::warning(translate('odoo_a_stream_runs_over_it'));

            return back();
        }
        SafeToast::success(translate('odoo_the_connection_is_gone'));

        return redirect()->route('admin.accounting.odoo.shops.index');
    }

    public function addStream(Request $request, int $account): RedirectResponse
    {
        $account = $this->connections->find($account);
        $companies = array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $this->centre->companies());
        $asked = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            // A stream that names none would take the papers of every company of the shop into the books of one.
            'legal_entity_id' => [$companies === [] ? 'nullable' : 'required', 'integer', Rule::in($companies)],
            'storefront_country' => ['nullable', 'string', Rule::in($this->centre->markets())],
            'channel' => ['nullable', Rule::enum(SalesChannel::class)],
        ]);
        try {
            $row = $this->settings->add(
                accountId: $account->id, companyId: (int) $asked['company_id'], legalEntityId: isset($asked['legal_entity_id']) ? (int) $asked['legal_entity_id'] : null,
                country: (string) ($asked['storefront_country'] ?? ''), channel: (string) ($asked['channel'] ?? ''), adminId: $this->admin(),
            );
        } catch (OdooStoppedHere $stopped) {
            return $this->refused($stopped);
        }

        return redirect()->route('admin.accounting.odoo.shops.streams.show', $row->id);
    }

    /** @return array{name: string, base_url: string, database?: string|null, login?: string|null, api_key?: string|null} */
    private function asked(Request $request, string $keyIs): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            // The key travels to this address, so on the live host it travels sealed.
            'base_url' => ['required', app()->isProduction() ? 'url:https' : 'url:http,https', 'max:255'],
            'database' => ['nullable', 'string', 'max:120'],
            'login' => ['nullable', 'string', 'max:160'],
            'api_key' => [$keyIs, 'string', 'min:8', 'max:255'],
        ]);
    }

    private function refused(OdooStoppedHere $stopped): RedirectResponse
    {
        SafeToast::warning(translate('odoo_it_did_not_happen'), Words::reason($stopped->reason) ?? $stopped->reason);

        return back();
    }

    private function admin(): int
    {
        return (int) auth('admin')->id();
    }
}
