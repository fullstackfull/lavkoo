<?php

namespace App\Http\Requests\Admin;

use App\Enums\SalesChannels\IntegrationCapability;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** What a marketplace account may do is switched on or approved with a reason that is kept in the audit trail; taking it back asks for none. */
class ChannelApprovalRequest extends FormRequest
{
    private const GIVES = ['enable', 'approve'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $capability = $this->route('capability');
        $this->errorBag = $capability === null ? 'approval_' . $this->route('scope') : 'capability_' . $capability;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->needsAReason() ? ['approval_reason' => ['required', 'string', 'min:5', 'max:500']] : [];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->needsAReason() && $this->route('scope') === ChannelOperations::SCOPE_BUYER_DATA_TRANSFER && (int) auth('admin')->user()?->admin_role_id !== 1) {
                $validator->errors()->add('approval_reason', translate('buyer_data_approval_master_admin_only'));
            }
        }];
    }

    public function reason(): ?string
    {
        return $this->validated('approval_reason');
    }

    private function needsAReason(): bool
    {
        $capability = $this->route('capability');

        return in_array($this->route('action'), self::GIVES, true) && ($capability === null || IntegrationCapability::from($capability)->needsApproval());
    }
}
