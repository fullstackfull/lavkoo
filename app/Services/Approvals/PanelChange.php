<?php

namespace App\Services\Approvals;

use App\Http\Requests\Admin\StorageTypeRequest;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\BusinessPage;
use App\Models\OfflinePaymentMethod;
use App\Models\SalesChannelAccount;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Identity\PlainRowId;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\Panel\WhatASecondPersonReads;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Staff\AdminStepUp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * What a request to the panel would change, read off the request itself: the change a second person is asked about.
 *
 * Everything the request carries is the change, and goes into its fingerprint. What a person may READ of it is a short list written here for
 * each action, because the rest of these forms is credentials and passwords: a field that is not on the list is named to the approver and
 * its value is never written down, so a new secret field is safe before anybody thinks of it.
 */
final class PanelChange
{
    /** What travels with a change and is no part of it: the proof of who sends it and the reason, which may be typed in other words. */
    private const NOT_THE_CHANGE = ['_token', '_method', '_step', AdminStepUp::PASSWORD_FIELD, SecondApprover::REASON_FIELD];

    /** @var array<string, list<string>> the fields in which a screen has always asked for a reason of its own, by action: they are the reason, and no part of the change */
    private const REASONS_OF_THEIR_OWN = ['store_switch' => ['reason'], 'stock_release' => ['reason', 'note'], 'integration_switch' => ['words']];

    /** @var array<string, list<string>> the fields whose VALUE the person who decides may read, by action */
    private const READABLE = [
        'role_change' => ['name', 'modules', 'role_id', 'status', 'email'],
        'credential_change' => [
            'gateway', 'mode', 'status', 'channel', 'name', 'country', 'active', 'driver', AccountOfThePage::FIELD, 'environment', 'label', 'company', 'merchant',
            'currency', 'confirmed_by', 'confirmed_on', 'reference', 'minimum_amount', 'maximum_amount', self::CONTRACT,
        ],
        'store_switch' => [
            'maintenance_mode', 'all_system', 'user_app', 'user_website', 'vendor_app', 'deliveryman_app', 'vendor_panel', 'maintenance_duration',
            'start_date', 'end_date', 'maintenance_message', 'status', 'vacation_duration_type', 'vacation_start_date', 'vacation_end_date',
            'vacation_note', 'mode', 'message', 'until', 'reference', 'confirmed_by', 'confirmed_on', 'shipping_method_id',
        ],
        'settlement_destination' => ['method_name', 'input_name', 'input_data', 'customer_input', 'customer_placeholder', 'status'],
        'stock_release' => ['mode'],
        'legal_page' => ['title', 'description', 'status'],
        'integration_switch' => ['key_name', 'type', 'status', 'enabled', 'allowed', 'dry_run', 'on', 'market', 'region', 'merchant', 'even_without_a_way'],
        'commission_rate' => [
            'commission', 'commission_status', 'label', 'scope_type', 'rate_type', 'percentage', 'fixed_amount', 'min_amount', 'max_amount', 'priority',
            'is_active', 'starts_at', 'ends_at',
        ],
    ];

    /** What a merchant's contract says, sent as a form within the form. The person who decides reads every line of it. */
    private const CONTRACT = 'contract';

    /** The screens that are one switch, and the field it is: a switch that is off sends nothing, and "off" is what the approver has to read. */
    private const SWITCHES = [
        'admin.custom-role.employee-role-status' => 'status',
        self::EMPLOYEE_SWITCH => 'status',
        'admin.third-party.payment-method.accounts.status' => 'status',
        'admin.third-party.payment-method.accounts.agreement' => 'status',
        'admin.business-settings.maintenance-mode' => 'maintenance_mode',
        'admin.business-settings.inhouse-shop-temporary-close' => 'status',
        'admin.business-settings.inhouse-shop-vacation-update' => 'status',
        'admin.third-party.offline-payment-method.update-status' => 'status',
        'admin.third-party.payment-method.payment-status' => 'status',
        self::BOTH_FORMS_OF_A_PAGE => 'status',
        'admin.pages-and-media.update-status' => 'status',
        'admin.zender.settings.toggle' => 'enabled',
        'admin.payments.gateways.switch' => 'on',
        'admin.sales-channels.accounts.writes' => 'allowed',
        'admin.sales-channels.accounts.dry-run' => 'dry_run',
        'admin.vendors.sales-commission-update' => 'commission_status',
        'admin.marketplace.commission-rules.store' => 'is_active',
        'admin.marketplace.commission-rules.update' => 'is_active',
        'admin.marketplace.commission-rules.toggle' => 'is_active',
    ];

    /** Saving a new page and saving one that exists have no name of their own, so both answer to the name of their group. */
    private const BOTH_FORMS_OF_A_PAGE = 'admin.pages-and-media.';

    private const PAGE_IS_SHOWN = 'customers_can_read_the_page';

    /** What a switch does, where its field is only called a status: beside an address that says "close", "off" would read as the closing being off. */
    private const WHAT_A_SWITCH_DOES = [
        'admin.business-settings.inhouse-shop-temporary-close' => 'the_in_house_shop_is_open',
        'admin.business-settings.inhouse-shop-vacation-update' => 'vacation_mode',
        self::BOTH_FORMS_OF_A_PAGE => self::PAGE_IS_SHOWN,
        'admin.pages-and-media.update-status' => self::PAGE_IS_SHOWN,
        'admin.sales-channels.accounts.writes' => 'writes_on_this_account',
        'admin.sales-channels.accounts.dry-run' => 'dry_run_mode',
        'admin.vendors.sales-commission-update' => 'its_own_commission',
        'admin.payments.gateways.switch' => 'the_new_pages_of_the_gateways_are_on',
        'admin.third-party.payment-method.accounts.agreement' => 'the_provider_takes_this_currency_through_this_account',
    ];

    /** The screen that names one of two places and switches it on or off. The person who decides reads the place the files go to. */
    private const STORAGE_OF_FILES = ['admin.third-party.storage-connection-settings.update-storage-type' => 'files_are_stored_in'];

    /** A form that sends its lines as two lists, the names and what stands beside them: they are read line by line, or an account number would stand beside the wrong name. */
    private const NAMES_BESIDE = ['input_data' => 'input_name', 'customer_placeholder' => 'customer_input'];

    /** How a switch says that it is on or off. A field that is not sent, or is sent empty, is off. */
    private const ON_OR_OFF = [null, '', '0', '1', 0, 1, false, true];

    /**
     * The screens on which a person says "for a day" or "for a week" and the page writes the two dates itself, counted from the moment it is
     * opened: the field that holds the length, the two dates, and how many days each length is.
     */
    private const COUNTED_FROM_NOW = [
        ['length' => 'maintenance_duration', 'from' => 'start_date', 'to' => 'end_date', 'days' => ['one_day' => 1, 'one_week' => 7]],
        ['length' => 'vacation_duration_type', 'from' => 'vacation_start_date', 'to' => 'vacation_end_date', 'days' => ['one_day' => 1]],
    ];

    /** The storefront steps whose market is the one in their address. Moving the default is not among them: it moves the whole platform's. */
    private const STEPS_OF_ONE_MARKET = [
        'admin.storefronts.ready', 'admin.storefronts.activate', 'admin.storefronts.pause', 'admin.storefronts.resume',
        'admin.storefronts.markets.*',
    ];

    private const MAIL_ACCOUNT_OF_ONE_MARKET = 'admin.notification-accounts.mail.save';

    /** The screens of a carrier's accounts: one country's, which the page names, or the platform-wide one, which belongs to no market. */
    private const CARRIER_ACCOUNTS = 'admin.fulfillment-providers.*';

    /** The page of the companies' own gateway accounts: a new one names its country, and a change is of the account its address names. */
    private const GATEWAY_ACCOUNTS = 'admin.third-party.payment-method.accounts.*';

    private const EMPLOYEE_SWITCH = 'admin.employee.status';

    private const EMPLOYEE_SCREENS = 'admin/employee/*';

    /** The most of a change, in bytes as the request keeps it, that a person is asked to read. A role that holds every module there is takes a twentieth. */
    private const MOST_SHOWN = 20000;

    /** @var array<string, int> the same where the change IS a text: a page of policies is read whole or not agreed to, and this is what the column of the request holds */
    private const MOST_SHOWN_OF_A_TEXT = ['legal_page' => 60000];

    public function __construct(
        private readonly ChannelAccountCountry $channelCountries,
        private readonly GatewayAccountRegistry $gatewayAccounts,
        private readonly GoodsWaitingToLeave $goods,
        private readonly WhatASecondPersonReads $paying,
    ) {
    }

    public function of(Request $request, GuardedAction $action): GuardedChange
    {
        $sent = $this->sent(request: $request, action: $action);
        $subject = $this->subjectOf(request: $request, action: $action);

        return new GuardedChange(
            action: $action,
            operation: $request->method() . ' ' . $request->route()->uri(),
            content: ['address' => $this->address(request: $request), 'sent' => $sent],
            facts: array_filter([
                'screen' => $request->path(),
                'about' => $this->about(request: $request, action: $action, subject: $subject),
                'shown' => $this->shown(request: $request, sent: $sent, action: $action),
                'fields' => $this->fieldsNamedOnly(sent: $sent, action: $action),
            ]),
            permissions: ApprovalAccess::modulesOf(route: $request->route()),
            country: $action === GuardedAction::StockRelease ? $this->goods->behind(request: $request)['country'] : $this->countryOf(request: $request),
            subject: $subject,
        );
    }

    /** The reason typed for a second person, or the one the screen has always asked for. */
    public function reasonOf(Request $request, GuardedAction $action): string
    {
        return collect([SecondApprover::REASON_FIELD, ...$this->reasonsOfItsOwn(action: $action)])
            ->map(static fn (string $field): string => SecondApprover::reasonIn($request->input($field)))
            ->first(static fn (string $typed): bool => $typed !== '', '');
    }

    /**
     * Whether a request gives one field two values: by its address and by its body, or by a text and by a file. No screen of the panel does it,
     * and which of the two a controller acts on depends on how it asks, so nobody could be told which one they would be approving.
     */
    public function saysTwoThings(Request $request): bool
    {
        $typed = $request->input();

        foreach ([$this->address(request: $request), $request->query()] as $named) {
            foreach (array_intersect_key($named, $typed) as $field => $value) {
                if (!$this->isTheSame($value, $typed[$field])) {
                    return true;
                }
            }
        }

        return array_intersect_key(array_filter($typed), array_filter($request->allFiles())) !== [];
    }

    /** Whether a screen that is one switch was sent something that is neither on nor off, so that a controller and the inbox could each read it their way. */
    public function isNeitherOnNorOff(Request $request): bool
    {
        $field = $this->switchOf(request: $request);

        return $field !== null && !in_array($request[$field], self::ON_OR_OFF, true);
    }

    /**
     * Whether part of a change could not be put before the person who decides. What they agree to is what they were shown, so nothing is cut
     * or left out: a change with a value inside a value, or with more than anybody would read, is not one they can be asked about.
     */
    public function cannotBeShownWhole(Request $request, GuardedAction $action, GuardedChange $change): bool
    {
        $shown = json_encode($change->facts, JSON_UNESCAPED_UNICODE);

        return $shown === false || strlen($shown) > (self::MOST_SHOWN_OF_A_TEXT[$action->value] ?? self::MOST_SHOWN)
            || array_filter($this->readable(sent: $this->sent(request: $request, action: $action), action: $action), $this->isMoreThanAListOfWords(...)) !== [];
    }

    /**
     * Closing an employee's account takes access away and gives none, and it is what a shop does the moment an account is in the wrong hands.
     * It asks for the password like every other write of staff management and never waits for a second person; opening the account again does.
     */
    public function onlyTakesAccessAway(Request $request): bool
    {
        return $request->routeIs(self::EMPLOYEE_SWITCH) && in_array($request->input('status'), [null, '', '0', 0, false], true);
    }

    /** @return array<string, mixed> everything the request carries that is the change */
    private function sent(Request $request, GuardedAction $action): array
    {
        return $this->withTheContractInWords(sent: $this->withoutDatesTheirLengthSays(sent: $request->except($this->notTheChange(action: $action))));
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private function withTheContractInWords(array $sent): array
    {
        if (!is_array($sent[self::CONTRACT] ?? null)) {
            return $sent;
        }
        $lines = array_filter(Arr::dot($sent[self::CONTRACT]), static fn (mixed $value): bool => is_scalar($value) && $value !== '');

        return [...$sent, self::CONTRACT => implode("\n", array_map(static fn (string $name, mixed $value): string => "{$name}: {$value}", array_keys($lines), $lines))];
    }

    /** @return list<string> */
    private function notTheChange(GuardedAction $action): array
    {
        return [...self::NOT_THE_CHANGE, ...$this->reasonsOfItsOwn(action: $action)];
    }

    /** @return list<string> */
    private function reasonsOfItsOwn(GuardedAction $action): array
    {
        return self::REASONS_OF_THEIR_OWN[$action->value] ?? [];
    }

    private function isTheSame(mixed $one, mixed $other): bool
    {
        return is_scalar($one) && is_scalar($other) ? (string) $one === (string) $other : $one === $other;
    }

    /** @return array<string, string> the parameters of the address, a bound model by its key */
    private function address(Request $request): array
    {
        return array_map(
            static fn (mixed $value): string => (string) ($value instanceof Model ? $value->getKey() : $value),
            $request->route()->parameters(),
        );
    }

    /**
     * The dates of "for a day" are other dates on the second attempt, which comes after somebody has approved the first. They are no part of
     * the change while they say no more than the length beside them: that it starts now and lasts that long. Dates of any other span, or of
     * another day, are what the person chose and stay part of it.
     *
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private function withoutDatesTheirLengthSays(array $sent): array
    {
        foreach (self::COUNTED_FROM_NOW as $screen) {
            $days = $screen['days'][is_string($sent[$screen['length']] ?? null) ? $sent[$screen['length']] : ''] ?? null;
            $from = $this->moment($sent[$screen['from']] ?? null);
            $to = $this->moment($sent[$screen['to']] ?? null);

            if ($days !== null && $from !== null && $to !== null && $this->startsNowAndLasts(days: $days, from: $from, to: $to)) {
                unset($sent[$screen['from']], $sent[$screen['to']]);
            }
        }

        return $sent;
    }

    /** The page writes the clock of the person's own computer, so "now" is the same day around the world and no closer. */
    private function startsNowAndLasts(int $days, Carbon $from, Carbon $to): bool
    {
        return abs($from->diffInHours(now())) <= 24 && abs($from->diffInHours($to) - 24 * $days) <= 1;
    }

    private function moment(mixed $typed): ?Carbon
    {
        return is_string($typed) && strtotime($typed) !== false ? Carbon::parse($typed) : null;
    }

    private function switchOf(Request $request): ?string
    {
        return self::SWITCHES[(string) $request->route()->getName()] ?? null;
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, bool|string> which way a screen that is one switch was switched, and every other value that may be read
     */
    private function shown(Request $request, array $sent, GuardedAction $action): array
    {
        $storage = self::STORAGE_OF_FILES[(string) $request->route()->getName()] ?? null;

        if ($storage !== null) {
            return [$storage => StorageTypeRequest::placeChosenIn(request: $request)];
        }

        $switch = $this->switchOf(request: $request);
        $values = array_map($this->inWords(...), array_diff_key($this->lineByLine(sent: $this->readable(sent: $sent, action: $action)), [(string) $switch => true]));

        return ($switch === null ? [] : [self::WHAT_A_SWITCH_DOES[(string) $request->route()->getName()] ?? $switch => $request->boolean($switch)])
            + $this->withTheRoleByName(shown: $values) + $this->paying->of(request: $request);
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private function lineByLine(array $sent): array
    {
        foreach (self::NAMES_BESIDE as $values => $names) {
            if (is_array($sent[$names] ?? null) && is_array($sent[$values] ?? null)) {
                $sent[$values] = array_map(
                    static fn (mixed $value, int|string $line): string => ($sent[$names][$line] ?? '') . ': ' . $value,
                    $sent[$values],
                    array_keys($sent[$values]),
                );
                unset($sent[$names]);
            }
        }

        return $sent;
    }

    /**
     * @param array<string, mixed> $sent
     * @return array<string, mixed> the fields that were filled in and whose value may be read
     */
    private function readable(array $sent, GuardedAction $action): array
    {
        return array_filter(
            array_intersect_key($sent, array_flip(self::READABLE[$action->value] ?? [])),
            static fn (mixed $value): bool => $value !== null && $value !== '',
        );
    }

    /** A list says each of its words once, however often it was sent. */
    private function inWords(mixed $value): string
    {
        return match (true) {
            is_array($value) => implode(', ', array_unique(array_filter($value, is_scalar(...)))),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private function isMoreThanAListOfWords(mixed $value): bool
    {
        return is_array($value) ? array_filter($value, static fn (mixed $one): bool => $one !== null && !is_scalar($one)) !== [] : !is_scalar($value);
    }

    /**
     * The role an employee is given, by the name a person knows it by: its number says nothing to whoever decides.
     *
     * @param array<string, string> $shown
     * @return array<string, string>
     */
    private function withTheRoleByName(array $shown): array
    {
        if (!isset($shown['role_id'])) {
            return $shown;
        }

        $role = AdminRole::query()->whereKey($shown['role_id'])->value('name') ?? '#' . $shown['role_id'];

        return ['role' => (string) $role] + array_diff_key($shown, ['role_id' => true]);
    }

    /**
     * @param array<string, mixed> $sent
     * @return list<string> the other fields that were filled in, by name alone
     */
    private function fieldsNamedOnly(array $sent, GuardedAction $action): array
    {
        $filled = array_filter($sent, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        return array_values(array_diff(array_map('strval', array_keys($filled)), self::READABLE[$action->value] ?? []));
    }

    private function countryOf(Request $request): ?string
    {
        $account = $request->route('account');

        return match (true) {
            $account instanceof SalesChannelAccount => $this->channelCountries->of($account),
            $request->routeIs(self::STEPS_OF_ONE_MARKET) => strtoupper((string) $request->route('country')),
            $request->routeIs(self::MAIL_ACCOUNT_OF_ONE_MARKET) => strtoupper(trim((string) $request->input('country'))),
            $request->routeIs(self::GATEWAY_ACCOUNTS) => $this->gatewayAccounts->ofRecord(id: (int) $account)?->storefront_country
                ?? (strtoupper(trim((string) $request->input('country'))) ?: null),
            $request->routeIs(self::CARRIER_ACCOUNTS) => AccountOfThePage::in($request)?->country ?: null,
            default => $this->paying->countryOf(request: $request),
        };
    }

    /**
     * What the change is of, by the name a person knows it by.
     *
     * @param array{type: class-string<Model>, id: int}|null $subject
     */
    private function about(Request $request, GuardedAction $action, ?array $subject): ?string
    {
        return match (true) {
            $subject !== null => $subject['type']::query()->whereKey($subject['id'])->value('name'),
            $action === GuardedAction::SettlementDestination => OfflinePaymentMethod::find(PlainRowId::in($request->route('id') ?? $request->input('id')))?->method_name,
            $action === GuardedAction::StockRelease => $this->goods->behind(request: $request)['order'],
            $action === GuardedAction::LegalPage => $this->pageNamedIn(request: $request)?->title,
            $action === GuardedAction::IntegrationSwitch => $this->paying->gatewayOf(request: $request) ?? $request->route('account')?->name,
            $action === GuardedAction::CommissionRate => WhoseCommission::namedIn(request: $request),
            default => null,
        };
    }

    /** The page as it is called today: a change may give it another title. A new page is named by the title it is given. */
    private function pageNamedIn(Request $request): ?BusinessPage
    {
        return match (true) {
            $request->filled('id') => BusinessPage::query()->find($request->input('id')),
            $request->filled('slug') => BusinessPage::query()->firstWhere('slug', $request->input('slug')),
            default => null,
        };
    }

    /** @return array{type: class-string<Model>, id: int}|null the role or the employee it is about, when it is about one that exists */
    private function subjectOf(Request $request, GuardedAction $action): ?array
    {
        $id = $request['id'];

        if ($action !== GuardedAction::RoleChange || !is_numeric($id)) {
            return null;
        }

        return ['type' => $request->is(self::EMPLOYEE_SCREENS) ? Admin::class : AdminRole::class, 'id' => (int) $id];
    }
}
