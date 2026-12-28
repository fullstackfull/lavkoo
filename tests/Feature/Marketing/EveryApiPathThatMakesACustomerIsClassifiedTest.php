<?php

namespace Tests\Feature\Marketing;

use App\Services\Marketing\MarketingConsentChoice;
use Tests\TestCase;

/**
 * Every place this platform makes a customer -- the customer API, the website, the panels, a settled payment -- is either a REGISTRATION that asks
 * for the marketing choice, or is declared here with the reason it asks for none (A2-13, I1-05).
 *
 * **The defect this shape prevents has already been paid for twice in this programme.** `crossBorderRefusal()` lived in `WebController`
 * and was called from one of its three checkouts; `GatewayCapabilityRegistry` held a default-deny fact that exactly one reporting surface
 * asked. A rule asked in four of five places is a rule nobody can rely on, and a census is the only thing that notices the fifth.
 *
 * So this reads the SOURCE of each controller rather than the behaviour: it says the call is there, and
 * {@see EveryDoorAsksForTheMarketingChoiceAndTheAccountPageKeepsItTest}, {@see ACheckoutThatOpensAnAccountAsksForTheMarketingChoiceTest},
 * {@see TheCustomerApiCarriesTheMarketingChoiceTest} and {@see TheFormsAskForTheMarketingChoiceTest} say what the call does.
 *
 * **Why some paths deliberately file nothing.** `MarketingConsentChoice` files a yes for a ticked box and a no for one that was shown and left
 * empty, and nothing for a box nobody was shown. A path with no form behind it has no box at all: a social LOGIN that creates an account on
 * first sign-in showed the customer nothing to tick, a till sale is somebody else typing a name, and an unrouted method is not a path. Filing a consent on any of those would be recording a decision nobody made, which is the one thing a
 * consent store must never do.
 */
class EveryApiPathThatMakesACustomerIsClassifiedTest extends TestCase
{
    /** The call that files a registration form's answer, as the controllers make it. */
    private const ASKS = 'recordAtRegistration(';

    /** The call that files the answer a checkout kept until its account was opened. */
    private const ASKS_BEFOREHAND = 'recordTheCarriedAnswers(';

    /** The call that files an account page's answer, which may also withdraw. */
    private const ASKS_ON_THE_ACCOUNT_PAGE = 'recordOnTheAccountPage(';

    /**
     * Every way a source file writes a customer that may not have been there: a repository's or the model's own. The table of the one-time codes
     * is written with `updateOrCreate` as well, so the repository has to be the customers' one.
     */
    private const MAKES_A_CUSTOMER = '/\bcustomerRepo->(?:add|updateOrCreate)\(|\bUser::(?:query\(\)->)?(?:create|forceCreate|firstOrCreate|updateOrCreate|insert\w*)\(/';

    /**
     * Every file that creates a customer, and what it does about the choice.
     *
     * `true` means the file must name {@see MarketingConsentChoice} and the registration call; a string is the reason it does not, and is
     * read by whoever adds the next one.
     *
     * @var array<string, true|string>
     */
    private const CREATES_A_CUSTOMER = [
        // The three routed registration paths of the customer app, and one method of the same controller that is not routed in v1 but
        // is the same form and is wired for the day it is.
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php' => true,
        // `registrationWithSocialMedia` here is routed as well, and it IS a registration form: the app shows the boxes beside the
        // social button. `social_login`'s own two creations are in the same file and file nothing -- they are a sign-in, and the file
        // therefore has to contain the call once rather than per creation, which is what this census can see.
        'app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php' => true,
        // A guest who asks for an account while ordering registers there, and the app shows the boxes beside that question. An order without
        // an account makes no customer row, so it has no choice to file.
        'app/Http/Controllers/RestAPI/v1/OrderController.php' => true,
        // A till sale: the person typing is the shop, not the customer.
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => 'a till makes the row for a walk-in customer, who was asked nothing',
        // Not routed anywhere in v1 (only `logout` of this controller is), so it is not a path a customer can reach.
        'app/Http/Controllers/RestAPI/v1/auth/PassportAuthController.php' => 'its register() is routed nowhere: v1 routes only this controller\'s logout',
        // ---- the WEBSITE and the panels, which are not this criterion's app half and are covered where they were built ----
        // The website's own registration, wired to the same service in round 10 (A2-13's first three clauses).
        'app/Http/Controllers/Customer/Auth/RegisterController.php' => true,
        // The form a visitor completes after a one-time code, and the one after a provider's sign-in: each is where that customer registers.
        'app/Http/Controllers/Customer/Auth/CustomerAuthController.php' => true,
        'app/Http/Controllers/Customer/Auth/SocialAuthController.php' => true,
        // An administrator typing a customer in, and a seller doing the same from the vendor panel: the person deciding is not the
        // customer, and a consent filed from either would be a decision somebody else made.
        'app/Http/Controllers/Admin/Customer/CustomerController.php' => 'an administrator types the customer in, and cannot decide for them',
        'app/Http/Controllers/Vendor/CustomerController.php' => 'a seller types the customer in from the panel, and cannot decide for them',
        // The website's checkout, where the same guest answered at the address step and the account is opened with the order.
        'app/Http/Controllers/Web/WebController.php' => true,
        // The same guest, whose checkout was paid through a gateway: the account is opened when the payment settles, with nobody at a form, so
        // what is filed is the answer the payment carried.
        'app/Utils/module-helper.php' => true,
    ];

    /** @return list<string> every file of the application that creates a customer row */
    private function filesThatMakeACustomer(): array
    {
        $found = [];

        foreach ($this->sourceFilesUnder(app_path()) as $path) {
            // Without its comments: a docblock that describes somebody else's creation makes no customer.
            $source = php_strip_whitespace($path);

            if (preg_match(self::MAKES_A_CUSTOMER, $source) === 1) {
                $found[] = str_replace(base_path() . '/', '', $path);
            }
        }

        sort($found);

        return $found;
    }

    /** @return list<string> */
    private function sourceFilesUnder(string $directory): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            /** @var \SplFileInfo $file */
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    public function test_every_file_that_makes_a_customer_is_on_the_census(): void
    {
        $undeclared = array_values(array_diff($this->filesThatMakeACustomer(), array_keys(self::CREATES_A_CUSTOMER)));

        $this->assertSame(
            [],
            $undeclared,
            "A controller makes a customer and is not on this census:\n  " . implode("\n  ", $undeclared)
                . "\n\nEither ask for the marketing choice there, or declare the reason it asks for none, in " . self::class . '.',
        );
    }

    public function test_the_census_names_no_file_that_has_stopped_making_customers(): void
    {
        $stale = array_values(array_diff(array_keys(self::CREATES_A_CUSTOMER), $this->filesThatMakeACustomer()));

        $this->assertSame([], $stale, "On the census and no longer making a customer:\n  " . implode("\n  ", $stale));
    }

    public function test_each_registration_path_really_asks_for_the_choice(): void
    {
        $silent = [];

        foreach (self::CREATES_A_CUSTOMER as $file => $expectation) {
            if ($expectation !== true) {
                continue;
            }

            $source = (string) file_get_contents(base_path($file));

            $files = str_contains($source, self::ASKS) || str_contains($source, self::ASKS_BEFOREHAND);
            if (!str_contains($source, 'MarketingConsentChoice') || !$files) {
                $silent[] = $file . ' calls neither ' . self::ASKS . ' nor ' . self::ASKS_BEFOREHAND;
            }
        }

        $this->assertSame([], $silent, "A registration path stopped asking for the marketing choice:\n  " . implode("\n  ", $silent));
    }

    /**
     * The ACCOUNT PAGES are not on the census above, because they make no customer -- they are the other half of the criterion and the
     * only surfaces that may WITHDRAW a grant, so they are named here on their own.
     */
    public function test_both_account_pages_ask_for_the_choice_and_may_withdraw_it(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v1/CustomerController.php' => 'the customer app\'s account page',
            'app/Http/Controllers/Web/UserProfileController.php' => 'the website\'s account page',
        ] as $file => $what) {
            $source = (string) file_get_contents(base_path($file));

            $this->assertStringContainsString('MarketingConsentChoice', $source, "{$what} must ask for the choice");
            $this->assertStringContainsString(self::ASKS_ON_THE_ACCOUNT_PAGE, $source, "{$what} must be able to withdraw a grant");
        }
    }

    /** The forms the website draws for a registration and for the account draw the boxes from the one partial, whose words the rows are filed with. */
    public function test_every_form_of_the_website_that_asks_draws_the_one_partial(): void
    {
        // The checkout draws the card that opens an account in one of two places: under the delivery address, or under the billing one of a
        // cart with nothing to deliver.
        $timesDrawn = ['customer-views/auth/register' => 1, 'customer-views/auth/_otp-update-info' => 1, 'users-profile/user-account' => 1, 'partials/_account-from-the-order' => 1];

        foreach ($timesDrawn as $page => $times) {
            $this->assertSame(
                $times,
                substr_count(
                    (string) file_get_contents(resource_path("themes/default/web-views/{$page}.blade.php")),
                    "@include('web-views.partials._marketing-consent-boxes'",
                ),
                "{$page} registers or edits a customer and shows no box, or shows it twice",
            );
        }

        $this->assertSame(2, substr_count(
            (string) file_get_contents(resource_path('themes/default/web-views/checkout/shipping.blade.php')),
            "@include('web-views.partials._account-from-the-order')",
        ), 'the checkout draws the card that opens an account in one of two places');
    }

    public function test_the_three_routed_registration_paths_each_ask_once_per_customer_they_create(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php'));

        $this->assertSame(
            substr_count($source, 'customerRepo->add('),
            substr_count($source, self::ASKS),
            'every creation in this controller is a registration form, so each one files the answer of the form that made it',
        );
    }

    /** One checkout opens its account with the order in three ways of paying, and each of them files the answer. */
    public function test_every_checkout_that_opens_an_account_files_the_answer_once_per_account_it_opens(): void
    {
        foreach ([
            'app/Http/Controllers/Web/WebController.php' => self::ASKS_BEFOREHAND,
            'app/Http/Controllers/RestAPI/v1/OrderController.php' => self::ASKS,
            'app/Utils/module-helper.php' => self::ASKS_BEFOREHAND,
        ] as $file => $call) {
            $source = php_strip_whitespace(base_path($file));

            $this->assertSame(preg_match_all(self::MAKES_A_CUSTOMER, $source), substr_count($source, $call), $file);
        }
    }

    public function test_the_declared_reasons_are_sentences_somebody_can_act_on(): void
    {
        foreach (self::CREATES_A_CUSTOMER as $file => $expectation) {
            if ($expectation === true) {
                continue;
            }

            $this->assertGreaterThan(25, strlen($expectation), "The reason given for {$file} is too short to be a reason");
        }
    }
}
