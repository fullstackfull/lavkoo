<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One section of a gateway's page. A limit that is not a figure of its currency is refused here and never dropped on the way. */
class GatewaySectionRequest extends FormRequest
{
    public const SECTIONS = ['running', 'accounts', 'markets', 'currencies', 'another-currency', 'channels', 'ways', 'another-way', 'order'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['rows' => ['required', 'array']] + match ($this->route('section')) {
            'running' => [
                'rows.*' => ['array:on,name_ar,name_en,environment'],
                'rows.*.on' => ['nullable', 'in:0,1'],
                'rows.*.name_ar' => ['nullable', 'string', 'max:60'],
                'rows.*.name_en' => ['nullable', 'string', 'max:60'],
                'rows.*.environment' => ['nullable', 'in:live,test'],
            ],
            'accounts' => ['rows.*' => ['required', 'in:0,1']],
            'markets' => ['rows.*' => ['array'], 'rows.*.*' => ['nullable', 'string', 'max:16']],
            'currencies' => [
                'rows.*' => ['array:on,min,max,from,until,priority,countries,products,closed'],
                'rows.*.on' => ['required', 'in:0,1'],
                'rows.*.min' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
                'rows.*.max' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
                'rows.*.from' => ['nullable', 'date_format:Y-m-d'],
                'rows.*.until' => ['nullable', 'date_format:Y-m-d'],
                'rows.*.priority' => ['required', 'integer', 'between:1,999'],
                'rows.*.countries' => ['nullable', 'string', 'max:400', 'regex:/^[A-Za-z\s,،]*$/u'],
                'rows.*.products' => ['nullable', 'string', 'max:1000', 'regex:/^[\w.:\-\s,،]*$/u'],
                'rows.*.closed' => ['array'],
                'rows.*.closed.*' => ['nullable', 'integer'],
            ],
            'another-currency' => ['rows.account' => ['required', 'integer'], 'rows.market' => ['required', 'string', 'max:16'], 'rows.currency' => ['required', Rule::in($this->currenciesOfTheGateway())]],
            'channels' => [
                'rows.*' => ['array:channels,methods'],
                'rows.*.channels' => ['array'],
                'rows.*.channels.*' => ['nullable', Rule::in(['', ...array_column(PaymentChannel::cases(), 'value')])],
                'rows.*.methods' => ['array'],
                'rows.*.methods.*' => ['nullable', Rule::in(['', ...$this->methodsOfTheGateway()])],
            ],
            'ways' => [
                'rows.*' => ['array:of,pays,shows,refunds,min,max,integration,hold_hours,gone'],
                'rows.*.of' => ['required', 'string', 'max:400'],
                'rows.*.pays' => ['nullable', 'in:0,1'],
                'rows.*.shows' => ['nullable', 'in:0,1'],
                'rows.*.refunds' => ['nullable', 'in:0,1'],
                'rows.*.min' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
                'rows.*.max' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
                'rows.*.hold_hours' => ['nullable', 'integer', 'between:1,720'],
                'rows.*.integration' => ['nullable', 'string', 'max:64', 'regex:/^[\w.:-]+$/'],
                'rows.*.gone' => ['nullable', 'in:0,1'],
            ],
            'another-way' => [
                'rows.of' => ['required', 'string', 'max:400'],
                'rows.kind' => ['required', Rule::in($this->methodsOfTheGateway())],
                'rows.programme' => ['nullable', 'string', 'required_with:rows.plan', 'regex:/^[a-z0-9_]{1,64}$/', Rule::requiredIf(fn (): bool => PaymentMethodKind::tryFrom((string) $this->input('rows.kind'))?->asksForAProgramme() === true)],
                'rows.plan' => ['nullable', 'string', 'max:191'],
            ],
            'order' => ['rows.*' => ['nullable', 'integer', 'between:1,99']],
        };
    }

    public function after(): array
    {
        return !in_array($this->route('section'), ['currencies', 'ways'], true) ? [] : [function (Validator $validator): void {
            foreach ((array) $this->input('rows') as $key => $row) {
                $row = (array) $row;
                $places = CurrencyMinorUnit::places(currencyCode: explode('|', (string) ($row['of'] ?? $key))[3] ?? '');
                foreach (['min', 'max'] as $limit) {
                    if (strlen(rtrim((string) substr((string) strrchr((string) ($row[$limit] ?? ''), '.'), 1), '0')) > $places) {
                        $validator->errors()->add("rows.$key.$limit", translate('this_currency_has_no_coin_that_small'));
                    }
                }
                if (preg_match('/^([A-Za-z]{2}([\s,،]+|$))*$/u', trim((string) ($row['countries'] ?? ''))) !== 1) {
                    $validator->errors()->add("rows.$key.countries", translate('name_the_countries_by_their_two_letters'));
                }
                if (filled($row['min'] ?? null) && filled($row['max'] ?? null) && is_numeric($row['min']) && is_numeric($row['max']) && bccomp($row['min'], $row['max'], 6) > 0) {
                    $validator->errors()->add("rows.$key.max", translate('the_most_is_less_than_the_least'));
                }
                if (filled($row['from'] ?? null) && filled($row['until'] ?? null) && $row['from'] > $row['until']) {
                    $validator->errors()->add("rows.$key.until", translate('it_ends_before_it_begins'));
                }
            }
        }];
    }

    /** @return array<string|int, mixed> */
    public function rows(): array
    {
        $rows = $this->validated('rows');

        return match ($this->route('section')) {
            'order' => array_map(static fn (?string $position): ?int => blank($position) ? null : (int) $position, $rows),
            'currencies' => array_map(self::withLists(...), $rows),
            'another-way' => $rows + ['programme' => null, 'plan' => null],
            default => $rows,
        };
    }

    /** Countries and products are typed in one line. @param array<string, mixed> $row @return array<string, mixed> */
    private static function withLists(array $row): array
    {
        foreach (array_intersect(['countries', 'products'], array_keys($row)) as $field) {
            $row[$field] = preg_split('/[\s,،]+/u', (string) $row[$field], flags: PREG_SPLIT_NO_EMPTY);
        }

        return $row;
    }

    /** @return list<string> */
    private function methodsOfTheGateway(): array
    {
        return array_map(static fn (PaymentMethodKind $method): string => $method->value, app(GatewayOverview::class)->describe(key: (string) $this->route('gateway'))?->methods ?? []);
    }

    /** @return list<string> */
    private function currenciesOfTheGateway(): array
    {
        $taken = app(GatewayOverview::class)->describe(key: (string) $this->route('gateway'))?->currencies;

        return $taken === null ? app(MarketsOfTheShop::class)->currencies() : array_keys($taken);
    }
}
