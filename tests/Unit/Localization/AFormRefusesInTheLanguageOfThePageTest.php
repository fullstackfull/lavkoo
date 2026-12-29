<?php

namespace Tests\Unit\Localization;

use App\Http\Middleware\Localization;
use App\Http\Requests\Admin\CouponAddRequest;
use App\Http\Requests\Admin\CouponUpdateRequest;
use App\Http\Requests\Vendor\CouponRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Only English held the sentences a form refuses a field with, so a shopper or an employee reading Arabic was refused in English.
 */
class AFormRefusesInTheLanguageOfThePageTest extends TestCase
{
    #[TestWith(['sa'])]
    #[TestWith(['ae'])]
    #[TestWith(['ks'])]
    public function test_the_sentence_and_the_name_of_the_field_are_arabic(string $language): void
    {
        app()->setLocale($language);

        $refusals = Validator::make(data: ['email' => 'no', 'amount' => 0], rules: ['email' => 'email', 'amount' => 'numeric|min:1', 'coupon_type' => 'required'])->errors()->all();

        $this->assertSame(['يجب أن يكون البريد الإلكتروني بريدًا إلكترونيًا صالحًا.', 'يجب ألا تقل قيمة المبلغ عن 1.', 'حقل نوع الكوبون مطلوب.'], $refusals);
    }

    #[TestWith(['sa'])]
    #[TestWith(['ae'])]
    #[TestWith(['ks'])]
    public function test_a_form_that_is_refused_after_the_page_was_written_is_refused_in_the_shops_language(string $language): void
    {
        session()->start();
        session()->put('local', $language);
        translate('name');

        $this->assertSame('حقل نوع الكوبون مطلوب.', Validator::make(data: [], rules: ['coupon_type' => 'required'])->errors()->first());
    }

    public function test_a_request_that_wrote_nothing_yet_is_refused_in_the_language_the_visitor_chose(): void
    {
        session()->start();
        session()->put('local', 'sa');
        $refusal = null;

        (new Localization())->handle(Request::create('/'), function () use (&$refusal): Response {
            $refusal = Validator::make(data: [], rules: ['coupon_type' => 'required'])->errors()->first();

            return new Response();
        });

        $this->assertSame('حقل نوع الكوبون مطلوب.', $refusal);
    }

    #[TestWith(['sa', 2, 'حقل رمز الكوبون مطلوب. (وخطأ آخر)'])]
    #[TestWith(['ae', 3, 'حقل رمز الكوبون مطلوب. (وخطآن آخران)'])]
    #[TestWith(['ks', 5, 'حقل رمز الكوبون مطلوب. (و4 أخطاء أخرى)'])]
    #[TestWith(['en', 3, 'The coupon code field is required. (and 2 more errors)'])]
    public function test_the_one_sentence_an_app_shows_says_how_many_more_there_are_in_the_same_language(string $language, int $fields, string $sentence): void
    {
        app()->setLocale($language);
        $rules = array_fill_keys(array_slice(['coupon_code', 'medium', 'claim_type', 'order_details_id', 'until'], 0, $fields), 'required');

        $this->assertSame($sentence, (new ValidationException(Validator::make(data: [], rules: $rules)))->getMessage());
    }

    public function test_an_english_reader_is_still_refused_in_english(): void
    {
        session()->start();
        session()->put('local', 'en');
        translate('name');

        $this->assertSame('The coupon type field is required.', Validator::make(data: [], rules: ['coupon_type' => 'required'])->errors()->first());
    }

    /** @param class-string<FormRequest> $form */
    #[TestWith([CouponAddRequest::class])]
    #[TestWith([CouponUpdateRequest::class])]
    #[TestWith([CouponRequest::class])]
    public function test_a_refused_coupon_calls_its_code_what_the_form_calls_it(string $form): void
    {
        session()->put('local', 'sa');
        $refusal = Validator::make(data: [], rules: ['code' => 'required'], attributes: (new $form())->attributes())->errors()->first();

        $this->assertSame('حقل ' . translate('coupon_code') . ' مطلوب.', $refusal);
    }

    #[TestWith(['l_name', 'last_name'])]
    #[TestWith(['max_discount', 'maximum_discount'])]
    #[TestWith(['approved_note', 'approval_note'])]
    #[TestWith(['tax_identification_number', 'taxpayer_identification_number(TIN)'])]
    #[TestWith(['digital_product_type', 'delivery_type'])]
    public function test_a_field_has_one_name_above_it_and_in_its_refusal(string $field, string $label): void
    {
        session()->put('local', 'sa');

        $this->assertSame(translate($label), (include resource_path('lang/sa/validation.php'))['attributes'][$field]);
    }

    public function test_every_sentence_names_what_the_english_one_names(): void
    {
        $arabic = Arr::dot(Arr::except(include resource_path('lang/sa/validation.php'), 'attributes'));
        $english = Arr::dot(include base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));

        foreach ($arabic as $rule => $sentence) {
            $this->assertArrayHasKey($rule, $english);
            $this->assertSame($this->namedIn($english[$rule]), $this->namedIn($sentence), $rule);
        }
    }

    private function namedIn(string $sentence): array
    {
        preg_match_all('/:[a-z]+/', $sentence, $names);

        return collect($names[0])->unique()->sort()->values()->all();
    }
}
