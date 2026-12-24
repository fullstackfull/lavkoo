<?php

namespace Tests\Feature\Payments;

use App\Enums\GlobalConstant;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The gateway a payment-method save names is one the screen configures.
 *
 * `PaymentMethodUpdateRequest::rules()` listed 36 gateway names in a `Rule::in(...)` written on a line of its own, directly under
 * `'gateway' => 'required'`. With no `=>` of its own that entry took the array's next integer key, so the list became the rule set of an
 * attribute named `0` -- and no request carries a field called `0`. The validator had nothing to apply it to, so for the life of the file
 * the screen's only bound on `gateway` was `required`: a PUT to `addon-payment-set` carrying any word at all was accepted, and
 * `UpdatePaymentConfig` wrote a `payment_config` settings row under it.
 *
 * The list also could not have been attached as it stood. It was typed out rather than read, and had fallen four gateways behind the list
 * the screen itself reads: `mtn_cash`, which has its own validation branch in this very file, its own controller, its own two tables and
 * its own card on the screen, plus `cashfree`, `instamojo` and `phonepe`. Attaching the literal would have made each of them
 * unconfigurable. The bound therefore comes from `GATEWAYS_PAYMENT_METHODS`, which is what the screen reads, plus the two
 * `payment_config` keys that are not gateways and have branches here, less the one gateway the screen has no form for: MyFatoorah's
 * credentials are written by its own page, encrypted by its own code, and what this form stores that code cannot read.
 *
 * `Tests\Unit\Ci\NoRuleBoundsAFieldByItsPositionTest` is the guard for the shape; this is the test for the vocabulary.
 */
class APaymentGatewayIsOneTheScreenConfiguresTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

        // `rules()` WRITES for one gateway: its `paymob_accept` branch calls Setting::updateOrCreate when neither a supported
        // country nor a secret key was posted. A validator that writes a row is its own question and is left alone here; the
        // table is declared so that asking the rule set about that gateway does not fall over.
        Schema::create('addon_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key_name');
            $table->json('live_values')->nullable();
            $table->json('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->boolean('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public static function wordsTheScreenDoesNotConfigure(): iterable
    {
        yield 'a word from nowhere' => ['banana'];
        yield 'a real gateway in the wrong case' => ['Stripe'];
        yield 'a real gateway with a trailing space' => ['stripe '];
        yield 'a payment method that is not a payment_config row' => ['cash_on_delivery'];
        yield 'a business setting that is not a payment_config row' => ['offline_payment'];
        yield 'a gateway that is configured on a page of its own' => ['fatoorah'];
    }

    public function test_the_rule_set_names_no_field_by_its_position(): void
    {
        $positional = array_filter(array_keys($this->theRuleSet(['gateway' => 'stripe'])), 'is_int');

        $this->assertSame(
            [],
            $positional,
            'a rule is attached to a field named by its position, so it is applied to an attribute no request carries: '
            . implode(', ', $positional),
        );
    }

    public function test_the_gateway_field_carries_the_vocabulary(): void
    {
        $this->assertSame(
            GlobalConstant::configurablePaymentGateways(),
            $this->theWordsTheGatewayFieldAllows(),
        );
    }

    #[DataProvider('wordsTheScreenDoesNotConfigure')]
    public function test_a_word_the_screen_does_not_configure_is_refused(string $word): void
    {
        $this->assertTrue(
            $this->refuses($word),
            'the screen accepted ' . var_export($word, true) . ' and would write a payment_config row under it',
        );
    }

    public function test_every_gateway_the_screen_configures_is_still_accepted(): void
    {
        foreach (GlobalConstant::configurablePaymentGateways() as $word) {
            $this->assertFalse($this->refuses($word), 'the screen refused ' . $word . ', which it configures');
        }
    }

    public function test_the_four_gateways_the_typed_out_list_had_fallen_behind_are_configurable(): void
    {
        foreach (['mtn_cash', 'cashfree', 'instamojo', 'phonepe'] as $gateway) {
            $this->assertContains($gateway, GlobalConstant::configurablePaymentGateways());
            $this->assertFalse($this->refuses($gateway));
        }
    }

    public function test_the_two_payment_config_keys_that_are_not_gateways_are_still_accepted(): void
    {
        $file = file_get_contents(base_path('app/Http/Requests/Admin/PaymentMethodUpdateRequest.php'));

        foreach (GlobalConstant::PAYMENT_CONFIG_KEYS_THAT_ARE_NOT_GATEWAYS as $key) {
            $this->assertStringContainsString(
                "\$this['gateway'] == '" . $key . "'",
                $file,
                $key . ' is in the vocabulary but this file has no branch for it',
            );
            $this->assertFalse($this->refuses($key));
        }
    }

    public function test_the_vocabulary_is_the_list_the_screen_reads_and_nothing_invented(): void
    {
        $vocabulary = GlobalConstant::configurablePaymentGateways();

        foreach (array_diff(array_column(GATEWAYS_PAYMENT_METHODS, 'key'), GlobalConstant::PAYMENT_GATEWAYS_WITH_A_FORM_OF_THEIR_OWN) as $gateway) {
            $this->assertContains($gateway, $vocabulary, $gateway . ' is a gateway the screen reads and cannot be configured');
        }

        foreach (array_diff(GlobalConstant::DEFAULT_PAYMENT_GATEWAYS, GlobalConstant::PAYMENT_GATEWAYS_WITH_A_FORM_OF_THEIR_OWN) as $gateway) {
            $this->assertContains($gateway, $vocabulary, $gateway . ' is one of the shipped gateways and cannot be configured');
        }

        $this->assertSame(
            GlobalConstant::PAYMENT_CONFIG_KEYS_THAT_ARE_NOT_GATEWAYS,
            array_values(array_diff($vocabulary, array_column(GATEWAYS_PAYMENT_METHODS, 'key'))),
            'the vocabulary carries a word that is neither a gateway the screen reads nor one of the two declared exceptions',
        );
    }

    /** The one gateway left out is one the screen itself leaves out, and it has the page that is given as the reason. */
    public function test_a_gateway_left_out_of_the_vocabulary_has_a_page_of_its_own(): void
    {
        $this->assertSame(['fatoorah'], GlobalConstant::PAYMENT_GATEWAYS_WITH_A_FORM_OF_THEIR_OWN);
        $this->assertContains('fatoorah', array_column(GATEWAYS_PAYMENT_METHODS, 'key'), 'it is still a gateway of this platform');
        $this->assertTrue(Route::has('admin.third-party.payment-method.myfatoorah.index'));
        $this->assertTrue(Route::has('admin.third-party.payment-method.myfatoorah.settings'));
    }

    public function test_a_save_naming_a_gateway_with_no_stored_row_is_refused_rather_than_answered_with_a_500(): void
    {
        // rules() used to read the gateway's `addon_settings` row and index it unconditionally, for two locals nothing read.
        // With no such row that is an ErrorException out of rules() itself, so the save answered a 500 before any rule could
        // refuse the word -- which is also why the bound added here would have been unreachable with the read left in place.
        $this->assertSame(
            ['gateway', 'mode'],
            array_keys($this->theRuleSet(['gateway' => 'a_gateway_no_installation_has'])),
        );
        $this->assertTrue($this->refuses('a_gateway_no_installation_has'));
    }

    public function test_the_rule_set_reads_no_row_that_may_not_be_there(): void
    {
        $file = file_get_contents(base_path('app/Http/Requests/Admin/PaymentMethodUpdateRequest.php'));

        $this->assertStringNotContainsString('$settings[', $file);
        $this->assertStringNotContainsString('settingRepo', $file);
    }

    private function theRuleSet(array $posted): array
    {
        // Built with `new` rather than through the container: FormRequestServiceProvider's afterResolving hook calls
        // validateResolved() the moment the container hands one over, which would validate the EMPTY current request
        // instead of the posted one. It needs no arguments now that the dead read of the gateway's stored row is gone.
        $request = PaymentMethodUpdateRequest::createFrom(
            Request::create('/admin/third-party/payment-method/addon-payment-set', 'PUT', $posted),
            new PaymentMethodUpdateRequest(),
        );
        $request->setContainer(app())->setRedirector(app('redirect'));

        return $request->rules();
    }

    /** @return list<string> the words the `gateway` field's own `Rule::in` allows */
    private function theWordsTheGatewayFieldAllows(): array
    {
        foreach ((array) $this->theRuleSet(['gateway' => 'stripe'])['gateway'] as $rule) {
            if ($rule instanceof In) {
                return array_values(array_map(
                    static fn (string $word): string => trim($word, '"'),
                    explode(',', substr((string) $rule, strlen('in:'))),
                ));
            }
        }

        $this->fail('the gateway field carries no Rule::in at all, so nothing bounds the word');
    }

    private function refuses(string $word): bool
    {
        $rules = $this->theRuleSet(['gateway' => $word]);

        try {
            app('validator')->make(['gateway' => $word], ['gateway' => $rules['gateway']])->validate();
        } catch (ValidationException) {
            return true;
        }

        return false;
    }
}
