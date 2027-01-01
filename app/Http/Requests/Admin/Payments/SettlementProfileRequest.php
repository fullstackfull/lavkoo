<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentSettlementProfile;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Payments\Settlements\Enums\Book;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\Cycle;
use App\Services\Payments\Settlements\Enums\Origin;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** When the money of a merchant account is due, what the provider keeps of it, and where it is booked. */
class SettlementProfileRequest extends FormRequest
{
    public const CHARGES = 12;

    private const AMOUNT = ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'];

    private const PERCENT = ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100'];

    public function authorize(SettlementsInSight $sight): bool
    {
        abort_unless($sight->isOpen(), 404);
        $stands = $this->route('profile');

        return $sight->mayDecide($this->input('market') ?: null) && ($stands === null || $sight->mayDecide(PaymentSettlementProfile::query()->findOrFail($stands)->market));
    }

    public function rules(SettlementsInSight $sight): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'market' => ['nullable', Rule::in(array_keys($sight->names()))],
            'currency' => ['nullable', 'alpha', 'size:3'],
            'company_id' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')],
            'channel' => ['nullable', Rule::enum(PaymentChannel::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'settled_currency' => ['required', 'alpha', 'size:3'],
            'books_currency' => ['nullable', 'alpha', 'size:3'],
            'cycle' => ['nullable', Rule::enum(Cycle::class)],
            'cycle_day' => ['nullable', 'integer', 'min:0', 'max:31'],
            'cut_off' => ['nullable', 'date_format:H:i'],
            'time_zone' => ['required', 'timezone'],
            'days_to_arrive' => ['nullable', 'integer', 'min:0', 'max:120'],
            'days_of_grace' => ['nullable', 'integer', 'min:0', 'max:120'],
            'tolerance' => self::AMOUNT,
            'statement_source_id' => ['nullable', 'integer', 'min:1'],
            'branch' => ['nullable', 'string', 'max:100'],
            'cost_centre' => ['nullable', 'string', 'max:100'],
            'contract_reference' => ['nullable', 'string', 'max:150'],
            'books' => ['nullable', 'array:' . implode(',', array_column(Book::cases(), 'value'))],
            'books.*' => ['nullable', 'string', 'max:100'],
            'charges' => ['nullable', 'array', 'max:' . self::CHARGES],
            'charges.*.charged_for' => ['required', Rule::enum(ChargedFor::class)],
            'charges.*.method' => ['required', Rule::enum(ChargedHow::class)],
            'charges.*.way' => ['nullable', Rule::enum(PaymentMethodKind::class)],
            'charges.*.programme' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'charges.*.origin' => ['nullable', Rule::enum(Origin::class)],
            'charges.*.percent' => self::PERCENT,
            'charges.*.fixed' => self::AMOUNT,
            'charges.*.least' => self::AMOUNT,
            'charges.*.most' => self::AMOUNT,
            'charges.*.tax_percent' => self::PERCENT,
            'charges.*.is_given_back' => ['nullable', 'boolean'],
            'charges.*.steps' => ['nullable', 'array', 'max:6'],
            'charges.*.steps.*.from' => self::AMOUNT,
            'charges.*.steps.*.to' => self::AMOUNT,
            'charges.*.steps.*.percent' => self::PERCENT,
        ];
    }

    /** A line nobody filled in is no charge. */
    protected function prepareForValidation(): void
    {
        $code = static fn (mixed $said): ?string => is_string($said) && $said !== '' ? CurrencyCode::canonical($said) : null;
        $charges = collect(is_array($this->input('charges')) ? $this->input('charges') : [])->filter(static fn (mixed $charge): bool => is_array($charge) && ($charge['charged_for'] ?? '') !== '')
            ->map(static fn (array $charge): array => ['steps' => collect(is_array($charge['steps'] ?? null) ? $charge['steps'] : [])->filter(static fn (mixed $step): bool => is_array($step) && ($step['percent'] ?? '') !== '')->values()->all()] + $charge)->values()->all();
        $this->merge(['currency' => $code($this->input('currency')), 'settled_currency' => $code($this->input('settled_currency')), 'books_currency' => $code($this->input('books_currency')), 'charges' => $charges]);
    }

    /** @return array<string, mixed> */
    public function says(): array
    {
        $told = collect($this->validated());
        $tolerance = $told->get('tolerance');

        return $told->except(['charges', 'tolerance', 'books', 'days_of_grace'])->all() + [
            'books' => array_filter($told->get('books') ?? [], static fn (?string $account): bool => filled($account)),
            'tolerances' => $tolerance === null ? [] : [$told->get('settled_currency') => (string) $tolerance],
            'days_of_grace' => (int) $told->get('days_of_grace'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function charges(): array
    {
        return array_map(static fn (array $charge): array => ['is_given_back' => isset($charge['is_given_back']) ? (bool) $charge['is_given_back'] : null, 'steps' => $charge['steps'] ?: null] + $charge, $this->validated('charges') ?? []);
    }
}
