<?php

namespace App\Http\Controllers\Admin\Odoo\Documents;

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
use App\Services\Odoo\Documents\Entries\Accounts;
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

/** The questions of the books only the owner answers: whose goods a seller's are, what points and gifts are, what a rider is, who books the cost of goods. */
class DocumentChoiceController extends Controller
{
    private const NO_TAX = 'none';

    /** The field of the form, and the setting it is: its domain, then its name there. */
    private const NUMBERS = [
        'agent_product' => OdooDomain::Invoicing->value . '.agent_product',
        'seller_goods_product' => OdooDomain::Commissions->value . '.seller_goods_product',
        'seller_goods_journal' => OdooDomain::Commissions->value . '.seller_goods_journal',
        'seller_share_product' => OdooDomain::Commissions->value . '.seller_share_product',
        'seller_share_journal' => OdooDomain::Commissions->value . '.seller_share_journal',
        'entry_journal' => OdooDomain::Payments->value . '.' . DocumentChoices::ENTRY_JOURNAL,
    ];

    private const GOODS_TAX = OdooDomain::Commissions->value . '.seller_goods_taxes';

    public function __construct(
        private readonly ChoicesOfAScope $choices,
        private readonly NamesOfTheBooks $names,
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
        $tax = $settings[self::GOODS_TAX] ?? $settings[self::GOODS_TAX . '.0'] ?? null;

        return view('admin-views.odoo.documents.choices', [
            'scopes' => $scopes,
            'chosen' => $chosen,
            'version' => $scope === null ? '' : $this->choices->version(scope: $scope),
            'names' => $this->names->of(scope: $scope),
            'accounts' => Accounts::ALL,
            'ofSellers' => $ofSellers,
            'shops' => $ofSellers === [] ? collect() : Seller::query()->with('shop')->findMany(array_keys($ofSellers))->mapWithKeys(static fn (Seller $seller): array => [$seller->id => $seller->shop?->name]),
            'values' => array_map(static fn (string $name): mixed => $settings[$name] ?? null, self::settingsOfTheFields()) + [
                'point_worth' => $settings[OdooDomain::Payments->value . '.' . DocumentChoices::POINT_WORTH] ?? null,
                'seller_goods_tax' => is_numeric($tax) ? 'number' : $tax,
                'seller_goods_tax_id' => is_numeric($tax) ? $tax : null,
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $number = ['nullable', 'integer', 'min:1'];
        $answer = Rule::in(DocumentChoices::ANSWERS[DocumentChoices::SELLER_SALES]);
        $given = $request->validate([
            'scope' => ['required', 'integer', Rule::exists('odoo_scopes', 'id')],
            'version' => ['required', 'string', 'max:40'],
            ...array_map(static fn (array $answers): array => ['nullable', Rule::in($answers)], DocumentChoices::ANSWERS),
            'point_worth' => ['nullable', 'required_if:points,' . DocumentChoices::WHEN_EARNED, 'decimal:0,6', 'gt:0', 'max:1000'],
            'of_seller' => ['nullable', 'array'],
            'of_seller.*' => ['nullable', $answer],
            'another_seller' => ['nullable', 'integer', Rule::exists('sellers', 'id')],
            'another_sells' => ['nullable', 'required_with:another_seller', $answer],
            'seller_goods_tax' => ['nullable', Rule::in([self::NO_TAX, 'number'])],
            'seller_goods_tax_id' => ['required_if:seller_goods_tax,number', ...$number],
            ...array_fill_keys(array_keys(self::NUMBERS), $number),
            ...array_fill_keys(array_map(static fn (string $account): string => "account_{$account}", Accounts::ALL), $number),
        ]);

        if (!$this->choices->save(scope: $this->scopes->byId((int) $given['scope']), chosen: $this->chosen(given: $given), version: $given['version'])) {
            throw ValidationException::withMessages(['version' => translate('somebody_else_changed_this_meanwhile')]);
        }
        SafeToast::success(translate('odoo_choices_were_saved'));

        return back();
    }

    public function names(int $scope): RedirectResponse
    {
        try {
            $this->names->read(scope: $this->scopes->byId($scope) ?? abort(404));
        } catch (OdooStoppedHere | ChannelUnavailableException | ChannelPermissionDenied) {
            SafeToast::warning(translate('odoo_could_not_be_read_now'));

            return back();
        }
        SafeToast::success(translate('odoo_names_were_read'));

        return back();
    }

    /**
     * @param array<string, mixed> $given
     * @return array<string, mixed>
     */
    private function chosen(array $given): array
    {
        $chosen = [];
        foreach (self::settingsOfTheFields() as $field => $name) {
            $answer = $given[$field] ?? null;
            $chosen[$name] = $answer === null || isset(DocumentChoices::ANSWERS[$field]) ? $answer : (int) $answer;
        }
        $chosen[OdooDomain::Payments->value . '.' . DocumentChoices::POINT_WORTH] = $given['point_worth'] ?? null;
        $chosen[self::GOODS_TAX] = ($given['seller_goods_tax'] ?? null) === 'number' ? [(int) $given['seller_goods_tax_id']] : ($given['seller_goods_tax'] ?? null);
        $ofSellers = ($given['of_seller'] ?? []) + (isset($given['another_seller']) ? [(int) $given['another_seller'] => null] : []);
        foreach ($ofSellers as $sellerId => $answer) {
            $isAnother = (int) ($given['another_seller'] ?? 0) === (int) $sellerId;
            $chosen[OdooDomain::Invoicing->value . '.' . DocumentChoices::SELLER_SALES_OF . '.' . (int) $sellerId] = $isAnother ? $given['another_sells'] : $answer;
        }

        return $chosen;
    }

    /** @return array<string, string> */
    private static function settingsOfTheFields(): array
    {
        $fields = self::NUMBERS;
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
