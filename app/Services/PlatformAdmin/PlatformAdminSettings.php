<?php

namespace App\Services\PlatformAdmin;

/**
 * The switch and the numbers of the platform admin API, read from config/gcc.php at the moment they are needed. A value that makes no sense
 * (zero, a negative number, text) means the default, and the lifetime of a token has a ceiling nothing configured can lift.
 */
final class PlatformAdminSettings
{
    public const MAX_TOKEN_TTL_MINUTES = 1440;

    private const DEFAULT_TOKEN_TTL_MINUTES = 480;

    private const DEFAULT_LOGIN_ATTEMPTS_PER_MINUTE = 5;

    private const DEFAULT_REQUESTS_PER_MINUTE = 120;

    private const DEFAULT_FAILED_LOGIN_AUDITS_PER_HOUR = 10;

    private const DEFAULT_MFA_CHALLENGE_TTL_MINUTES = 5;

    private const MAX_MFA_CHALLENGE_TTL_MINUTES = 15;

    private const DEFAULT_MFA_MAX_CHALLENGE_ATTEMPTS = 5;

    private const MAX_MFA_CHALLENGE_ATTEMPTS = 10;

    private const DEFAULT_MFA_LOCKOUT_FAILURES = 10;

    private const MAX_MFA_LOCKOUT_FAILURES = 20;

    private const DEFAULT_MFA_LOCKOUT_MINUTES = 15;

    private const MAX_MFA_LOCKOUT_MINUTES = 60;

    private const DEFAULT_SESSION_IDLE_MINUTES = 60;

    private const MAX_SESSION_IDLE_MINUTES = 1440;

    private const DEFAULT_SESSION_MAX_CONCURRENT = 5;

    private const MAX_SESSION_MAX_CONCURRENT = 20;

    /** What an environment value of the second-factor switch may say to turn it off. Everything else, a typo or a blank included, leaves it on. */
    private const SECOND_FACTOR_OFF_VALUES = ['0', 'false', 'off', 'no'];

    private const DEFAULT_WINDOW_DAYS = 30;

    private const DEFAULT_MAX_WINDOW_DAYS = 92;

    private const DEFAULT_STEP_UP_MINUTES = 5;

    /** A step-up older than this is not a step-up, whatever the configuration says. */
    private const MAX_STEP_UP_MINUTES = 15;

    private const DEFAULT_WEIGHTY_STEP_UP_MINUTES = 2;

    private const DEFAULT_EXPORTS_PER_HOUR = 3;

    private const MAX_EXPORTS_PER_HOUR = 20;

    private const DEFAULT_ACTS_PER_HOUR = 240;

    private const MAX_ACTS_PER_HOUR = 1000;

    private const DEFAULT_ZERO_STOCK_WARNING_COUNT = 10;

    private const DEFAULT_ZERO_STOCK_CRITICAL_COUNT = 50;

    /**
     * Stock below zero is not an ordinary state of a shop, so its numbers are far lower than the zero-stock ones: ONE product sold below zero is
     * already information, five is a warning and twenty is critical. The owner sets the real numbers for a Saudi-sized catalogue, as they do for
     * every other alert (L-09's open decision).
     */
    private const DEFAULT_OVERSOLD_WARNING_COUNT = 5;

    private const DEFAULT_OVERSOLD_CRITICAL_COUNT = 20;

    private const DEFAULT_PENDING_AGE_HOURS = 24;

    private const DEFAULT_PENDING_WARNING_COUNT = 5;

    private const DEFAULT_PENDING_CRITICAL_COUNT = 20;

    /** A health signal of this many rows is a warning. One row is information; the owner sets the real numbers per signal (L-09's open decision). */
    private const DEFAULT_HEALTH_WARNING_COUNT = 5;

    private const DEFAULT_HEALTH_CRITICAL_COUNT = 20;

    /** Only a real boolean true switches the API on: a string or a number that merely looks true does not. */
    public function enabled(): bool
    {
        return config('gcc.platform_admin.enabled') === true;
    }

    /** Whether the page of the panel may give access and enrol a second factor. Withdrawing there is never switched off. */
    public function accessFromThePanel(): bool
    {
        return config('gcc.platform_admin.access_from_the_panel') === true;
    }

    /**
     * Whether a sign-in takes the second factor. It fails closed: only a real boolean false, or the text of one that an environment file can hold
     * (`false`, `0`, `off`, `no`, in any case), switches it off; a typo, a blank value or a missing entry is on.
     */
    public function mfaRequired(): bool
    {
        $configured = config('gcc.platform_admin.mfa.required');

        if (is_bool($configured)) {
            return $configured;
        }

        return !is_scalar($configured) || !in_array(strtolower(trim((string) $configured)), self::SECOND_FACTOR_OFF_VALUES, true);
    }

    public function mfaChallengeTtlMinutes(): int
    {
        return min($this->positiveInteger(key: 'mfa.challenge_ttl_minutes', default: self::DEFAULT_MFA_CHALLENGE_TTL_MINUTES), self::MAX_MFA_CHALLENGE_TTL_MINUTES);
    }

    public function mfaMaxChallengeAttempts(): int
    {
        return min($this->positiveInteger(key: 'mfa.max_challenge_attempts', default: self::DEFAULT_MFA_MAX_CHALLENGE_ATTEMPTS), self::MAX_MFA_CHALLENGE_ATTEMPTS);
    }

    public function mfaLockoutFailures(): int
    {
        return min($this->positiveInteger(key: 'mfa.lockout_failures', default: self::DEFAULT_MFA_LOCKOUT_FAILURES), self::MAX_MFA_LOCKOUT_FAILURES);
    }

    public function mfaLockoutMinutes(): int
    {
        return min($this->positiveInteger(key: 'mfa.lockout_minutes', default: self::DEFAULT_MFA_LOCKOUT_MINUTES), self::MAX_MFA_LOCKOUT_MINUTES);
    }

    /** How long a session may go unused before it is over. */
    public function sessionIdleMinutes(): int
    {
        return min($this->positiveInteger(key: 'session.idle_minutes', default: self::DEFAULT_SESSION_IDLE_MINUTES), self::MAX_SESSION_IDLE_MINUTES);
    }

    /** How many sessions of one admin may be open at once. */
    public function sessionMaxConcurrent(): int
    {
        return min($this->positiveInteger(key: 'session.max_concurrent', default: self::DEFAULT_SESSION_MAX_CONCURRENT), self::MAX_SESSION_MAX_CONCURRENT);
    }

    public function tokenTtlMinutes(): int
    {
        $configured = $this->positiveInteger(key: 'token_ttl_minutes', default: self::DEFAULT_TOKEN_TTL_MINUTES);

        return min($configured, self::MAX_TOKEN_TTL_MINUTES);
    }

    public function loginAttemptsPerMinute(): int
    {
        return $this->positiveInteger(key: 'login_attempts_per_minute', default: self::DEFAULT_LOGIN_ATTEMPTS_PER_MINUTE);
    }

    public function requestsPerMinute(): int
    {
        return $this->positiveInteger(key: 'requests_per_minute', default: self::DEFAULT_REQUESTS_PER_MINUTE);
    }

    public function failedLoginAuditsPerHour(): int
    {
        return $this->positiveInteger(key: 'failed_login_audit_per_hour', default: self::DEFAULT_FAILED_LOGIN_AUDITS_PER_HOUR);
    }

    /**
     * How long a proof of the second factor stays fresh for an action that asks for one again (L-15). At most 15: the point of a step-up is that it
     * was made minutes ago, and a window long enough to cover a coffee break is not one.
     */
    public function stepUpMinutes(): int
    {
        return min($this->positiveInteger(key: 'step_up_minutes', default: self::DEFAULT_STEP_UP_MINUTES), self::MAX_STEP_UP_MINUTES);
    }

    /**
     * How long that proof stays fresh for the acts that weigh most (F-048): what a product costs, how many of it there are, and the theme customers see.
     * Never longer than for the other acts, whatever is configured, because an act that weighs more must not be easier to do.
     */
    public function weightyStepUpMinutes(): int
    {
        return min($this->positiveInteger(key: 'weighty_step_up_minutes', default: self::DEFAULT_WEIGHTY_STEP_UP_MINUTES), $this->stepUpMinutes());
    }

    /** How many exports one admin may ask for in an hour. At most 20: an export is a bounded read of a market, not a way to walk the platform. */
    public function exportsPerHour(): int
    {
        return min($this->positiveInteger(key: 'exports_per_hour', default: self::DEFAULT_EXPORTS_PER_HOUR), self::MAX_EXPORTS_PER_HOUR);
    }

    /** How many acts of daily management one admin may make in an hour. Arranging a page takes dozens of small ones, so the number is far above the exports'. */
    public function actsPerHour(): int
    {
        return min($this->positiveInteger(key: 'acts_per_hour', default: self::DEFAULT_ACTS_PER_HOUR), self::MAX_ACTS_PER_HOUR);
    }

    /** The longest span of days any query of the API may read. */
    public function windowDaysMax(): int
    {
        return $this->positiveInteger(key: 'window_days_max', default: self::DEFAULT_MAX_WINDOW_DAYS);
    }

    /** The length of the window of an overview that does not ask for one, never longer than the longest. */
    public function windowDaysDefault(): int
    {
        return min($this->positiveInteger(key: 'window_days_default', default: self::DEFAULT_WINDOW_DAYS), $this->windowDaysMax());
    }

    public function zeroStockWarningCount(): int
    {
        return $this->positiveInteger(key: 'alerts.zero_stock_warning_count', default: self::DEFAULT_ZERO_STOCK_WARNING_COUNT);
    }

    /** Never below the warning count, so that the levels of one alert stay in order whatever is configured. */
    public function zeroStockCriticalCount(): int
    {
        return max($this->positiveInteger(key: 'alerts.zero_stock_critical_count', default: self::DEFAULT_ZERO_STOCK_CRITICAL_COUNT), $this->zeroStockWarningCount());
    }

    public function oversoldWarningCount(): int
    {
        return $this->positiveInteger(key: 'alerts.oversold_warning_count', default: self::DEFAULT_OVERSOLD_WARNING_COUNT);
    }

    /** Never below the warning count, so that the levels of one alert stay in order whatever is configured. */
    public function oversoldCriticalCount(): int
    {
        return max($this->positiveInteger(key: 'alerts.oversold_critical_count', default: self::DEFAULT_OVERSOLD_CRITICAL_COUNT), $this->oversoldWarningCount());
    }

    public function pendingAgeHours(): int
    {
        return $this->positiveInteger(key: 'alerts.pending_age_hours', default: self::DEFAULT_PENDING_AGE_HOURS);
    }

    public function pendingWarningCount(): int
    {
        return $this->positiveInteger(key: 'alerts.pending_warning_count', default: self::DEFAULT_PENDING_WARNING_COUNT);
    }

    /** Never below the warning count. */
    public function pendingCriticalCount(): int
    {
        return max($this->positiveInteger(key: 'alerts.pending_critical_count', default: self::DEFAULT_PENDING_CRITICAL_COUNT), $this->pendingWarningCount());
    }

    /**
     * The count at which one health signal becomes a warning. One signal, one pair of numbers, so that a ruling on any of them changes
     * configuration rather than code (L-09's open decision names the thresholds as the owner's).
     */
    public function healthAlertWarningCount(string $signal): int
    {
        return $this->positiveInteger(key: "alerts.health.{$signal}_warning_count", default: self::DEFAULT_HEALTH_WARNING_COUNT);
    }

    /** Never below the warning count of the same signal, so its levels stay in order whatever is configured. */
    public function healthAlertCriticalCount(string $signal): int
    {
        return max(
            $this->positiveInteger(key: "alerts.health.{$signal}_critical_count", default: self::DEFAULT_HEALTH_CRITICAL_COUNT),
            $this->healthAlertWarningCount(signal: $signal),
        );
    }

    /**
     * Whether the operators' phones are told of alerts: the API itself is on, this is on, and the owner has named both what is sent and the push project it
     * is sent through. It ships off with nothing named, and any one of the three left out sends nothing.
     */
    public function alertPushIsOn(): bool
    {
        return $this->enabled() && config('gcc.platform_admin.alerts.push.enabled') === true && $this->alertPushSeverities() !== [] && $this->alertPushProject() !== '';
    }

    /** @return list<string> the severities that are sent, of the ones there are: a word that is none of them names nothing */
    public function alertPushSeverities(): array
    {
        $named = array_map(static fn (string $word): string => strtolower(trim($word)), explode(',', (string) config('gcc.platform_admin.alerts.push.severities')));

        return array_values(array_intersect(PlatformAlertService::SEVERITIES, $named));
    }

    /** The push project the owner approved for this, or an empty text while there is none. */
    public function alertPushProject(): string
    {
        return trim((string) config('gcc.platform_admin.alerts.push.project'));
    }

    private function positiveInteger(string $key, int $default): int
    {
        $configured = (int) config("gcc.platform_admin.{$key}");

        return $configured < 1 ? $default : $configured;
    }
}
