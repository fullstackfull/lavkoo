<?php

namespace Tests\Feature\Marketing;

use App\Services\Marketing\MarketingConsentChoice;
use Tests\TestCase;

/**
 * Every place the customer API makes a customer is either a REGISTRATION that asks for the marketing choice, or is declared here with the
 * reason it asks for none (A2-13, I1-05).
 *
 * **The defect this shape prevents has already been paid for twice in this programme.** `crossBorderRefusal()` lived in `WebController`
 * and was called from one of its three checkouts; `GatewayCapabilityRegistry` held a default-deny fact that exactly one reporting surface
 * asked. A rule asked in four of five places is a rule nobody can rely on, and a census is the only thing that notices the fifth.
 *
 * So this reads the SOURCE of each controller rather than the behaviour: it says the call is there, and
 * {@see TheCustomerApiCarriesTheMarketingChoiceTest} and {@see TheFormsAskForTheMarketingChoiceTest} say what the call does.
 *
 * **Why some paths deliberately file nothing.** `MarketingConsentChoice` writes a grant per TICKED channel and nothing for a box left
 * unticked, because an untouched box is not a decision. A path with no form behind it has no box at all: a social LOGIN that creates an
 * account on first sign-in showed the customer nothing to tick, a guest order and a till sale are somebody else typing a name, and an
 * unrouted method is not a path. Filing a consent on any of those would be recording a decision nobody made, which is the one thing a
 * consent store must never do.
 */
class EveryApiPathThatMakesACustomerIsClassifiedTest extends TestCase
{
    /** The call that files a registration form's answer, as the controllers make it. */
    private const ASKS = 'recordAtRegistration(';

    /** The call that files an account page's answer, which may also withdraw. */
    private const ASKS_ON_THE_ACCOUNT_PAGE = 'recordOnTheAccountPage(';

    /**
     * Every file under the customer API that creates a customer, and what it does about the choice.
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
        // A GUEST order writes a customer row for the person who typed an address into a checkout; no marketing box was shown and no
        // account was asked for, so there is no choice to file.
        'app/Http/Controllers/RestAPI/v1/OrderController.php' => 'a guest order makes the row, and a guest was shown no box to tick',
        // A till sale: the person typing is the shop, not the customer.
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => 'a till makes the row for a walk-in customer, who was asked nothing',
        // Not routed anywhere in v1 (only `logout` of this controller is), so it is not a path a customer can reach.
        'app/Http/Controllers/RestAPI/v1/auth/PassportAuthController.php' => 'its register() is routed nowhere: v1 routes only this controller\'s logout',
        // ---- the WEBSITE and the panels, which are not this criterion's app half and are covered where they were built ----
        // The website's own registration, wired to the same service in round 10 (A2-13's first three clauses).
        'app/Http/Controllers/Customer/Auth/RegisterController.php' => true,
        // Laravel's scaffolded web registration, which this platform does not route: the customer registration above is the one.
        'app/Http/Controllers/Auth/RegisterController.php' => 'the scaffolded controller, routed nowhere on this platform',
        // An administrator typing a customer in, and a seller doing the same from the vendor panel: the person deciding is not the
        // customer, and a consent filed from either would be a decision somebody else made.
        'app/Http/Controllers/Admin/Customer/CustomerController.php' => 'an administrator types the customer in, and cannot decide for them',
        'app/Http/Controllers/Vendor/CustomerController.php' => 'a seller types the customer in from the panel, and cannot decide for them',
        // The website's guest checkout, the same reading as the API's guest order.
        'app/Http/Controllers/Web/WebController.php' => 'a guest checkout makes the row, and a guest was shown no box to tick',
    ];

    /** @return list<string> every file under app/Http/Controllers that creates a customer row */
    private function filesThatMakeACustomer(): array
    {
        $found = [];

        foreach ($this->sourceFilesUnder(base_path('app/Http/Controllers')) as $path) {
            $source = (string) file_get_contents($path);

            if (str_contains($source, 'customerRepo->add(') || str_contains($source, 'User::create(')) {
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

            if (!str_contains($source, 'MarketingConsentChoice') || !str_contains($source, self::ASKS)) {
                $silent[] = $file . ' does not call ' . self::ASKS;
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

    public function test_the_three_routed_registration_paths_each_ask_once_per_customer_they_create(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php'));

        $this->assertSame(
            substr_count($source, 'customerRepo->add('),
            substr_count($source, self::ASKS),
            'every creation in this controller is a registration form, so each one files the answer of the form that made it',
        );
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
