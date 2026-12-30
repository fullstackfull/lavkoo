<?php

namespace App\Services\Monitoring;

use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\OneTimeCodeBlock;
use App\Services\Identity\WhoAProviderVouchesFor;
use App\Services\Platform\Policy;
use App\Services\Staff\AdminSecondFactor;
use App\Services\Staff\AdminStepUp;
use Throwable;

/**
 * What the shop could shut and has not: each of them waits for its owner, because shutting it by itself would lock somebody out. Nothing is switched here,
 * it is only told, with the way to the place where it is decided.
 */
final readonly class WhatIsLeftOpen
{
    private const HOUSES = ['google' => 'Google', 'facebook' => 'Facebook'];

    public function __construct(private Policy $policy, private AdminSecondFactor $secondFactor, private AdminStepUp $stepUp, private OneTimeCodeBlock $codes, private VisitorsBehindOneServer $visitors)
    {
    }

    /** @return list<array{loud: string, title: string, text: string, href: ?string, way: ?string, server: ?string}> */
    public function lines(): array
    {
        try {
            return array_values(array_filter([$this->visitorsThatLookLikeOne(), ...$this->houses(), $this->oldReleases(), $this->codeOfTheHighestRole(), $this->passwordAskedAgain(), $this->wrongCodes(), $this->wrongPasswords()]));
        } catch (Throwable $failure) {
            report($failure);

            return [];
        }
    }

    /** @return array<string, ?string>|null */
    private function visitorsThatLookLikeOne(): ?array
    {
        return !$this->visitors->isSaidBy(request: request()) ? null : self::line(
            loud: 'warning',
            title: translate('the_shop_cannot_tell_its_visitors_apart'),
            text: translate('a_server_stands_in_front_of_the_shop_and_all_visitors_seem_to_come_from_it_until_its_address_is_entered_the_limits_against_guessing_are_wider'),
            server: 'TRUSTED_PROXIES',
        );
    }

    /** @return list<array<string, ?string>> */
    private function houses(): array
    {
        return array_map(static fn (string $house): array => self::line(
            loud: 'warning',
            title: strtr(translate(':house_does_not_know_yet_which_apps_are_yours'), [':house' => self::HOUSES[$house] ?? ucfirst($house)]),
            text: translate('until_the_client_ids_of_your_apps_are_entered_a_sign_in_made_for_another_app_is_taken_too'),
            href: route('admin.third-party.social-login.view'),
            way: translate('enter_the_client_ids_of_your_apps'),
        ), WhoAProviderVouchesFor::housesThatDoNotAskForWhom());
    }

    /** @return array<string, ?string>|null */
    private function oldReleases(): ?array
    {
        return !$this->policy->get(key: GuestIdentifier::THE_RULE) ? null : self::line(
            loud: 'info',
            title: translate('guests_with_an_old_release_of_the_app_may_still_buy_without_the_new_proof'),
            text: translate('turn_this_off_once_the_old_releases_are_out_of_use'),
            href: route('admin.settings.policies.group', ['group' => 'security']),
            way: translate('open_the_operating_rules_of_security'),
        );
    }

    /** @return array<string, ?string>|null */
    private function codeOfTheHighestRole(): ?array
    {
        $without = count($this->secondFactor->accountsWithoutOne());
        if ($this->secondFactor->isRequired()) {
            return $without === 0 ? null : self::line(
                loud: 'warning',
                title: strtr(translate('accounts_of_the_highest_role_that_cannot_sign_in_without_a_code_of_their_own_:count'), [':count' => InWords::figure(value: $without)]),
                server: 'php artisan gcc:platform-admin:mfa:enroll {admin_id}',
            );
        }

        return self::line(
            loud: 'warning',
            title: translate('the_highest_role_of_the_panel_signs_in_with_a_password_only'),
            text: $without === 0
                ? translate('a_code_beside_the_password_can_be_asked_every_account_of_that_role_has_one')
                : strtr(translate('a_code_beside_the_password_can_be_asked_accounts_that_need_one_first_:count'), [':count' => InWords::figure(value: $without)]),
            server: ($without === 0 ? '' : 'php artisan gcc:platform-admin:mfa:enroll {admin_id}, php artisan gcc:platform-admin:mfa:confirm {admin_id}, ') . 'GCC_ADMIN_SECOND_FACTOR=true',
        );
    }

    /** @return array<string, ?string>|null */
    private function passwordAskedAgain(): ?array
    {
        return $this->stepUp->isRequired() ? null : self::line(
            loud: 'info',
            title: translate('weighty_changes_of_the_panel_do_not_ask_for_the_password_again'),
            text: translate('it_can_be_asked_again_before_each_of_them_on_the_server'),
            server: 'GCC_ADMIN_STEP_UP=true',
        );
    }

    /** @return array<string, ?string>|null */
    private function wrongCodes(): ?array
    {
        $seconds = $this->codes->blockLength();

        return $seconds >= OneTimeCodeBlock::SHORTEST_THAT_COUNTS ? null : self::shortWait(title: $seconds === 0
            ? translate('after_wrong_codes_nobody_is_made_to_wait')
            : strtr(translate('after_wrong_codes_the_door_stays_shut_for_:seconds_seconds_only'), [':seconds' => InWords::figure(value: $seconds)]));
    }

    /** @return array<string, ?string>|null */
    private function wrongPasswords(): ?array
    {
        $seconds = getWebConfig(name: 'temporary_login_block_time');

        return $seconds === null || (int) $seconds >= OneTimeCodeBlock::SHORTEST_THAT_COUNTS ? null : self::shortWait(title: (int) $seconds === 0
            ? translate('after_wrong_passwords_nobody_is_made_to_wait')
            : strtr(translate('after_wrong_passwords_the_door_stays_shut_for_:seconds_seconds_only'), [':seconds' => InWords::figure(value: (int) $seconds)]));
    }

    /** @return array<string, ?string> */
    private static function shortWait(string $title): array
    {
        return self::line(
            loud: 'warning',
            title: $title,
            text: translate('ten_minutes_are_600_seconds_whoever_guesses_codes_then_gets_nowhere'),
            href: route('admin.system-setup.login-settings.otp-setup'),
            way: translate('open_the_page_of_wrong_tries_and_waiting'),
        );
    }

    /** @return array{loud: string, title: string, text: string, href: ?string, way: ?string, server: ?string} */
    private static function line(string $loud, string $title, string $text = '', ?string $href = null, ?string $way = null, ?string $server = null): array
    {
        return compact('loud', 'title', 'text', 'href', 'way', 'server');
    }
}
