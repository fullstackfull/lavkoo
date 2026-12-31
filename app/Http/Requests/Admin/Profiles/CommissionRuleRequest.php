<?php

namespace App\Http\Requests\Admin\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionRule as Agreement;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommissionRuleRequest extends FormRequest
{
    private const MOST = 999999999;

    /** What an agreement is about, and where each is looked up. */
    private const ABOUT = ['product' => 'products', 'list' => 'profile_collections', 'brand' => 'brands', 'category' => 'categories', 'type' => 'profile_types'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        $kind = $this->string('kind')->toString();
        $hasAPart = in_array($kind, [Agreement::PERCENT, Agreement::MIXED], true);
        $hasAnAmount = in_array($kind, [Agreement::EACH, Agreement::ORDER, Agreement::MIXED], true);
        $namesMoney = $hasAnAmount || $kind === Agreement::STEPS || $this->filled('min_amount') || $this->filled('max_amount');

        return ($this->route('rule') === null ? $this->whoAndWhat() : []) + [
            'kind' => ['required', Rule::in(Agreement::KINDS)],
            'percent' => [Rule::requiredIf($hasAPart), 'nullable', 'numeric', $hasAPart ? 'gt:0' : 'min:0', 'max:100'],
            'fixed_amount' => [Rule::requiredIf($hasAnAmount), 'nullable', 'numeric', $hasAnAmount ? 'gt:0' : 'min:0', 'max:' . self::MOST],
            'currency' => [Rule::requiredIf($namesMoney), 'nullable', 'string', Rule::exists('currencies', 'code')],
            'min_amount' => ['nullable', 'numeric', 'min:0', 'max:' . self::MOST],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'max:' . self::MOST, ...($this->filled('min_amount') && (float) $this->input('max_amount') > 0 ? ['gte:min_amount'] : [])],
            'base' => ['required', Rule::in(Agreement::BASES)],
            'steps' => ['array', 'max:6'],
            'steps.*.from' => ['nullable', 'numeric', 'min:0', 'max:' . self::MOST],
            'steps.*.percent' => ['nullable', 'numeric', 'gt:0', 'max:100'],
            'storefront_country' => ['nullable', 'string', Rule::in(StorefrontResolver::fromConfig()->countriesOffered())],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', ...($this->filled('starts_at') ? ['after:starts_at'] : ['after:now'])],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->input('kind') === Agreement::STEPS && $this->steps() === []) {
                $validator->errors()->add('steps', translate('write_at_least_one_step'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function asAnAgreement(): array
    {
        $sent = $this->validated();
        $kind = $sent['kind'];
        $scope = $sent['scope'] ?? null;
        $about = $scope === null ? [] : [
            'scope' => $scope,
            'scope_id' => isset(self::ABOUT[$scope]) ? (int) $sent[$scope . '_id'] : 0,
            'profile_id' => match ($scope) {
                'list' => (int) ProfileCollection::query()->whereKey($sent['list_id'])->value('profile_id'),
                'type', 'shop' => null,
                default => isset($sent['profile_id']) ? (int) $sent['profile_id'] : null,
            },
        ];
        $agreement = $about + [
            'kind' => $kind,
            'percent' => in_array($kind, [Agreement::PERCENT, Agreement::MIXED], true) ? $sent['percent'] : 0,
            'fixed_amount' => in_array($kind, [Agreement::EACH, Agreement::ORDER, Agreement::MIXED], true) ? $sent['fixed_amount'] : 0,
            'min_amount' => $kind === Agreement::NONE ? 0 : $sent['min_amount'] ?? 0,
            'max_amount' => $kind === Agreement::NONE ? 0 : $sent['max_amount'] ?? 0,
            'steps' => $kind === Agreement::STEPS ? $this->steps() : null,
        ];
        $namesMoney = $kind === Agreement::STEPS || $agreement['fixed_amount'] > 0 || $agreement['min_amount'] > 0 || $agreement['max_amount'] > 0;

        return $agreement + ['currency' => $namesMoney ? $sent['currency'] : null, 'storefront_country' => (string) ($sent['storefront_country'] ?? '')] + array_intersect_key($sent, ['base' => 0, 'starts_at' => 0, 'ends_at' => 0, 'note' => 0]);
    }

    /** @return array<string, ValidationRule|array|string> */
    private function whoAndWhat(): array
    {
        $scope = $this->string('scope')->toString();
        $rules = ['scope' => ['required', Rule::in(Agreement::SCOPES)], 'profile_id' => [Rule::requiredIf($scope === 'profile'), 'nullable', 'integer', Rule::exists('public_profiles', 'id')]];

        return $rules + (isset(self::ABOUT[$scope]) ? [$scope . '_id' => ['required', 'integer', Rule::exists(self::ABOUT[$scope], 'id')]] : []);
    }

    /** @return list<array{from: float, percent: float}> */
    private function steps(): array
    {
        return collect((array) $this->input('steps'))->filter(static fn (mixed $step): bool => is_array($step) && is_numeric($step['percent'] ?? null) && $step['percent'] > 0)
            ->map(static fn (array $step): array => ['from' => (float) ($step['from'] ?? 0), 'percent' => (float) $step['percent']])->sortBy('from')->values()->all();
    }
}
