<?php

namespace App\Http\Controllers\Admin\Odoo\Documents;

use App\Enums\Odoo\InvoiceIssuer;
use App\Enums\Odoo\OdooDomain;
use App\Http\Controllers\Controller;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Seller;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Choices\ChoicesOfAScope;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\NamesOfTheBooks;
use App\Services\Odoo\Documents\Choices\NumbersOfTheBooks;
use App\Services\Odoo\Documents\Choices\WhatIsMissing;
use App\Services\Odoo\Documents\Entries\Accounts;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Payments\WaysOfTheShop;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\SalesChannels\Exceptions\ChannelPermissionDenied;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use App\Services\Staff\StaffCompanyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The questions of the books only the owner answers: whose goods a seller's are, what points and gifts are, what a rider is, who books the cost of goods. Beside them stand the journals, services and accounts of Odoo the documents need. */
class DocumentChoiceController extends Controller
{
    private const NO_TAX = 'none';

    private const THIS_TAX = 'number';

    private const JOURNAL = OdooDomain::Payments->value . '.journal.';

    private const REFUND_JOURNAL = OdooDomain::Payments->value . '.refund_journal.';

    private const COPIES = OdooDomain::Invoicing->value . '.copies';

    /** What is answered with one of a few words and is no question of the books, by its field. */
    private const WORDS = [
        'issuer' => OdooDomain::Invoicing->value . '.issuer',
        'tills' => OdooDomain::Invoicing->value . '.tills',
    ];

    public function __construct(
        private readonly ChoicesOfAScope $choices,
        private readonly NamesOfTheBooks $names,
        private readonly WhatIsMissing $missing,
        private readonly WaysOfTheShop $ways,
        private readonly Scopes $scopes,
        private readonly StaffCompanyScope $staff,
    ) {
    }

    public function index(Request $request): View
    {
        $scopes = Schema::hasTable('odoo_scopes') ? $this->scopesOfThisEmployee() : collect();
        $chosen = (int) $request->query('scope', $scopes->keys()->first());
        $scope = $scopes->has($chosen) ? $this->scopes->byId($chosen) : null;
        abort_if($scope === null && $scopes->isNotEmpty(), 404);
        $settings = $scope === null ? [] : $this->choices->of(scope: $scope);
        $ofSellers = $scope === null ? [] : $this->choices->sellersOfTheirOwn(scope: $scope);

        return view('admin-views.odoo.documents.choices', [
            'scopes' => $scopes,
            'chosen' => $chosen,
            'version' => $scope === null ? '' : $this->choices->version(scope: $scope),
            'names' => $this->names->of(scope: $scope),
            'accounts' => Accounts::ALL,
            'missing' => $scope === null ? [] : $this->missing->of(scope: $scope),
            'ways' => $this->ways->of(scope: $scope, named: self::waysOf(settings: $settings)),
            'journals' => self::under(settings: $settings, name: self::JOURNAL),
            'refundJournals' => self::under(settings: $settings, name: self::REFUND_JOURNAL),
            'ofSellers' => $ofSellers,
            'shops' => $ofSellers === [] ? collect() : Seller::query()->with('shop')->findMany(array_keys($ofSellers))->mapWithKeys(static fn (Seller $seller): array => [$seller->id => $seller->shop?->name]),
            'values' => array_map(static fn (string $name): mixed => $settings[$name] ?? null, self::settingsOfTheFields()) + [
                'point_worth' => $settings[OdooDomain::Payments->value . '.' . DocumentChoices::POINT_WORTH] ?? null,
                'copies' => ($settings[self::COPIES] ?? false) === true,
            ] + self::taxes(settings: $settings),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $number = ['nullable', 'integer', 'min:1'];
        $answer = Rule::in(DocumentChoices::ANSWERS[DocumentChoices::SELLER_SALES]);
        $given = $request->validate([
            'scope' => ['required', 'integer', Rule::exists('odoo_scopes', 'id')],
            'version' => ['required', 'string', 'max:40'],
            'issuer' => ['nullable', Rule::enum(InvoiceIssuer::class)],
            'tills' => ['nullable', Rule::in([OrdersOfAScope::BY_THE_SESSION])],
            'copies' => ['nullable', 'boolean'],
            'journal' => ['array'],
            'journal.*' => $number,
            'refund_journal' => ['array'],
            'refund_journal.*' => $number,
            ...array_map(static fn (array $answers): array => ['nullable', Rule::in($answers)], DocumentChoices::ANSWERS),
            'point_worth' => ['nullable', 'required_if:points,' . DocumentChoices::WHEN_EARNED, 'decimal:0,6', 'gt:0', 'max:1000'],
            'of_seller' => ['nullable', 'array'],
            'of_seller.*' => ['nullable', $answer],
            'another_seller' => ['nullable', 'integer', Rule::exists('sellers', 'id')],
            'another_sells' => ['nullable', 'required_with:another_seller', $answer],
            ...collect(NumbersOfTheBooks::TAXES)->keys()->flatMap(static fn (string $paper): array => [
                "{$paper}_tax" => ['nullable', Rule::in([self::NO_TAX, self::THIS_TAX])],
                "{$paper}_tax_id" => ["required_if:{$paper}_tax," . self::THIS_TAX, ...$number],
            ]),
            ...array_fill_keys(array_keys(NumbersOfTheBooks::ALL), $number),
            ...array_fill_keys(array_map(static fn (string $account): string => "account_{$account}", Accounts::ALL), $number),
        ]);

        $scope = $this->scopes->byId((int) $given['scope']);
        if (!$this->choices->save(scope: $scope, chosen: $this->chosen(given: $given, scope: $scope), version: $given['version'])) {
            throw ValidationException::withMessages(['version' => translate('somebody_else_changed_this_meanwhile')]);
        }
        SafeToast::success(translate('odoo_choices_were_saved'));

        return back();
    }

    public function names(Request $request, int $scope): RedirectResponse
    {
        $asked = $request->validate(['guest' => ['nullable', 'string', 'min:2', 'max:80']]);
        $read = $this->scopes->byId($scope) ?? abort(404);
        $guest = $this->choices->of(scope: $read)[NumbersOfTheBooks::settingOf(field: 'guest_partner')] ?? null;
        try {
            $this->names->read(scope: $read, guest: $asked['guest'] ?? null, guestChosen: $guest === null ? null : (int) $guest);
        } catch (OdooStoppedHere | ChannelUnavailableException | ChannelPermissionDenied) {
            SafeToast::warning(translate('odoo_could_not_be_read_now'));

            return back();
        }
        SafeToast::success(translate('odoo_names_were_read'));

        return back();
    }

    /**
     * Only what the form held is changed: a page that does not know a setting leaves it as it was.
     *
     * @param array<string, mixed> $given
     * @return array<string, mixed>
     */
    private function chosen(array $given, OdooScope $scope): array
    {
        $chosen = [];
        foreach (self::settingsOfTheFields() as $field => $name) {
            if (array_key_exists($field, $given)) {
                $isAWord = isset(DocumentChoices::ANSWERS[$field]) || isset(self::WORDS[$field]);
                $chosen[$name] = $given[$field] === null || $isAWord ? $given[$field] : (int) $given[$field];
            }
        }
        if (array_key_exists('point_worth', $given)) {
            $chosen[OdooDomain::Payments->value . '.' . DocumentChoices::POINT_WORTH] = $given['point_worth'];
        }
        if (array_key_exists('copies', $given)) {
            $chosen[self::COPIES] = (bool) $given['copies'] ?: null;
        }
        foreach (array_keys(NumbersOfTheBooks::TAXES) as $paper) {
            if (array_key_exists("{$paper}_tax", $given)) {
                $chosen[NumbersOfTheBooks::taxesOf(paper: $paper)] = $given["{$paper}_tax"] === self::THIS_TAX ? [(int) $given["{$paper}_tax_id"]] : $given["{$paper}_tax"];
            }
        }
        $chosen += $this->journalsOfTheWays(given: $given, scope: $scope);
        $ofSellers = ($given['of_seller'] ?? []) + (isset($given['another_seller']) ? [(int) $given['another_seller'] => null] : []);
        foreach ($ofSellers as $sellerId => $answer) {
            $isAnother = (int) ($given['another_seller'] ?? 0) === (int) $sellerId;
            $chosen[OdooDomain::Invoicing->value . '.' . DocumentChoices::SELLER_SALES_OF . '.' . (int) $sellerId] = $isAnother ? $given['another_sells'] : $answer;
        }

        return $chosen;
    }

    /**
     * The name of a way comes from the browser, so only those the page showed are taken.
     *
     * @param array<string, mixed> $given
     * @return array<string, int|null>
     */
    private function journalsOfTheWays(array $given, OdooScope $scope): array
    {
        $known = $this->ways->of(scope: $scope, named: self::waysOf(settings: $this->choices->of(scope: $scope)));
        $chosen = [];
        foreach ([self::JOURNAL => 'journal', self::REFUND_JOURNAL => 'refund_journal'] as $setting => $field) {
            foreach (array_intersect_key($given[$field] ?? [], $known) as $way => $journal) {
                $chosen[$setting . $way] = $journal === null ? null : (int) $journal;
            }
        }

        return $chosen;
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private static function waysOf(array $settings): array
    {
        return array_keys(self::under(settings: $settings, name: self::JOURNAL) + self::under(settings: $settings, name: self::REFUND_JOURNAL));
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed> by what follows the name
     */
    private static function under(array $settings, string $name): array
    {
        return collect($settings)->filter(static fn (mixed $value, string $setting): bool => str_starts_with($setting, $name) && is_numeric($value))
            ->mapWithKeys(static fn (mixed $value, string $setting): array => [substr($setting, strlen($name)) => $value])->all();
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed> for each paper whether it has no tax or one, and which
     */
    private static function taxes(array $settings): array
    {
        $fields = [];
        foreach (array_keys(NumbersOfTheBooks::TAXES) as $paper) {
            $name = NumbersOfTheBooks::taxesOf(paper: $paper);
            $tax = $settings[$name] ?? $settings["{$name}.0"] ?? null;
            $fields["{$paper}_tax"] = is_numeric($tax) ? self::THIS_TAX : $tax;
            $fields["{$paper}_tax_id"] = is_numeric($tax) ? $tax : null;
        }

        return $fields;
    }

    /** @return array<string, string> */
    private static function settingsOfTheFields(): array
    {
        $fields = self::WORDS + collect(NumbersOfTheBooks::ALL)->map(static fn (array $kept, string $field): string => NumbersOfTheBooks::settingOf(field: $field))->all();
        foreach (DocumentChoices::DOMAIN_OF as $question => $domain) {
            $fields[$question] = "{$domain->value}.{$question}";
        }
        foreach (Accounts::ALL as $account) {
            $fields["account_{$account}"] = OdooDomain::Payments->value . '.' . DocumentChoices::ACCOUNT . ".{$account}";
        }

        return $fields;
    }

    /** @return Collection<int, string> */
    private function scopesOfThisEmployee(): Collection
    {
        return OdooScopeRow::query()->orderBy('id')->get()->filter(fn (OdooScopeRow $row): bool => $this->staff->allows($row->legal_entity_id))->mapWithKeys(static fn (OdooScopeRow $row): array => [
            $row->id => implode(' · ', array_filter([$row->company_name ?: '#' . $row->company_id, $row->storefront_country, $row->channel])),
        ]);
    }
}
