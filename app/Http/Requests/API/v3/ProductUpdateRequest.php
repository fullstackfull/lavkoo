<?php
namespace App\Http\Requests\API\v3;

use App\Traits\ResponseHandler;
use Illuminate\Foundation\Http\FormRequest;
use App\Http\Requests\Concerns\RefusesAnUploadTheInstallationWillNotTake;
use App\Rules\DisallowedExtension;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Modules\TaxModule\app\Traits\VatTaxManagement;

class ProductUpdateRequest extends FormRequest
{
    use RefusesAnUploadTheInstallationWillNotTake;
    use ResponseHandler;
    use VatTaxManagement;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $productId = $this->route('id');
        return [
            'name' => 'required',
            'category_id' => 'required',
            'product_type' => 'required',
            'unit' => 'required_if:product_type,==,physical',
            'discount_type' => 'required|in:percent,flat',
            'lang' => 'required',
            'thumbnail' => getRulesStringForImageValidation(
                rules: ['nullable'],
                skipMimes: ['.svg'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true
            ),
            'unit_price' => 'required|min:1',
            'discount' => 'required|gt:-1',
            'shipping_cost' => 'required_if:product_type,==,physical|gt:-1',
            'minimum_order_qty' => 'required|numeric|min:1',
            'code' => 'required|min:6|max:20|regex:/^[a-zA-Z0-9]+$/|unique:products,code,' . $productId,
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'name.required' => translate('Product name is required!'),
            'category_id.required' => translate('category is required!'),
            'unit.required_if' => translate('Unit is required!'),
            'code.min' => translate('The code must be positive!'),
            'code.digits_between' => translate('The code must be minimum 6 digits!'),
            'code.required' => translate('Product code sku is required!'),
            'minimum_order_qty.required' => translate('The minimum order quantity is required!'),
            'minimum_order_qty.min' => translate('The minimum order quantity must be positive!'),
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $taxData = $this->getTaxSystemType();
            $productWiseTax = $taxData['productWiseTax'] && !$taxData['is_included'];
            if ($productWiseTax && (!isset($this->tax_ids) || empty(json_decode($this->tax_ids, true)))) {
                $validator->errors()->add('tax', translate('Please_add_your_product_tax') . '!');
            }
            // The same three questions the web form asks of this field, and read as a FILE: `$this->preview_file` is whatever the
            // post carried, so a plain string in it called getClientOriginalExtension() on a string -- a 500 from the check that
            // exists to refuse the file.
            $previewFile = $this->file('preview_file');
            if ($previewFile) {
                if ($this->theUploadIsOverTheInstallationsLimit(file: $previewFile)) {
                    $validator->errors()->add('files', $this->theLimitTheInstallationHas());
                } elseif ($this->theUploadsExtensionIsRefused(file: $previewFile)) {
                    $validator->errors()->add('files', $this->theExtensionsNoUploadMayCarry());
                }
            }
            // Discount validation
            $discount = $this->discount_type == 'percent' ? (($this->unit_price / 100) * $this->discount) : $this->discount;
            if ($this->unit_price <= $discount) {
                $validator->errors()->add('unit_price', translate('Discount can not be more or equal to the price!'));
            }
        });
    }
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'errors' => $this->errorProcessor($validator),
            ], 403)
        );
    }
}
