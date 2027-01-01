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
            'rows' => ['required', 'array'],
            'rows.*' => ['array:position,on'],
            'rows.*.position' => ['nullable', 'integer', 'between:1,99'],
            'rows.*.on' => ['nullable', 'in:0,1'],
        ];
    }

    /** @return array<string, array{position: ?int, on: ?bool}> */
    public function rows(): array
    {
        return array_map(static fn (array $row): array => [
            'position' => filled($row['position'] ?? null) ? (int) $row['position'] : null,
            'on' => filled($row['on'] ?? null) ? $row['on'] === '1' : null,
        ], $this->validated('rows'));
    }
}
