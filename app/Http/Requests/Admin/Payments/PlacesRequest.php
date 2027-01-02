<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlacesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['required', 'string', 'max:16'],
            'currency' => ['nullable', 'string', 'size:3'],
            'channel' => ['nullable', Rule::enum(PaymentChannel::class)],
            'default' => ['nullable', 'string', 'max:60'],
            'rows' => ['required_without:ways', 'array'],
            'rows.*' => ['array:position,on'],
            'rows.*.position' => ['nullable', 'integer', 'between:1,99'],
            'rows.*.on' => ['nullable', 'in:0,1'],
            'ways' => ['array'],
            'ways.*' => ['array:of,position'],
            'ways.*.of' => ['required', 'string', 'max:120'],
            'ways.*.position' => ['nullable', 'integer', 'between:1,99'],
            'carriers' => ['array'],
            'carriers.*' => ['array:of,priority'],
            'carriers.*.of' => ['required', 'string', 'max:400'],
            'carriers.*.priority' => ['required', 'integer', 'between:1,999'],
        ];
    }

    /** @return array<string, array{position: ?int, on: ?bool}> */
    public function rows(): array
    {
        return array_map(static fn (array $row): array => [
            'position' => filled($row['position'] ?? null) ? (int) $row['position'] : null,
            'on' => filled($row['on'] ?? null) ? $row['on'] === '1' : null,
        ], $this->validated('rows', []));
    }

    /** @return array<string, ?int> where the customer finds each way */
    public function positions(): array
    {
        return array_map(static fn (mixed $position): ?int => blank($position) ? null : (int) $position, array_column($this->validated('ways', []), 'position', 'of'));
    }

    /** @return array<string, int> which account carries a way first */
    public function priorities(): array
    {
        return array_map(intval(...), array_column($this->validated('carriers', []), 'priority', 'of'));
    }
}
