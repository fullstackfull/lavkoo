<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The five figures that throttle one-time codes and sign-in attempts, checked as the screen that writes them already says they are.
 *
 * `SystemLoginSetupController::updateOtpSetup` took a plain `Request` and wrote all five raw. Its own form
 * (`admin-views/system-setup/login-settings/otp-setup`) declares `required` and `min="0"` on every one of them and carries a
 * `data-required-msg` for each, and the server applied none of it. What that let through was not cosmetic:
 *
 *  - **a word was stored as the figure.** `getWebConfig(name: 'maximum_otp_hit') ?? 5` then answers `'abc'`, and the verify path's
 *    `$verificationData['otp_hit_count'] >= $maxOTPHit` compares an integer against a non-numeric string, which PHP 8 settles as a
 *    string comparison: `'1' >= 'abc'` is false. The attempt block stops being reached at all.
 *  - **a negative was stored as a length.** `temporary_block_time = -5` is a block that has already run out when it is written.
 *
 * An absent field is the one case that was already safe: it wrote NULL, and every read falls back to its own documented default on
 * NULL. It is required here all the same, because the form says it is.
 *
 * The bounds are the form's, not new ones. `min:0` is what each input declares, so **zero is still storable**, and that is deliberate:
 * zero disables the OTP attempt block and the sign-in block (see the characterisation in
 * `Tests\Feature\Security\TheOtpThrottleFiguresAreCheckedTest`), but whether zero ought to mean "off" or be refused outright is a
 * decision about which requests are refused on a live installation, and it belongs in a change of its own where it can be seen. The
 * same reasoning is why `OneTimeCodeResendBlockTest` pins the block length as it stands rather than correcting it here.
 *
 * No `max` either: the form declares none, and a ceiling on how long an operator may block someone for is the same kind of decision.
 */
class OtpSetupRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    /** How many wrong codes or passwords are counted: whole attempts, so an integer. */
    private const COUNTS = 'required|integer|min:0';

    /** The three figures the form offers in seconds and accepts to two decimal places (`step="0.01"`). */
    private const SECONDS = 'required|numeric|min:0';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'maximum_otp_hit' => self::COUNTS,
            'otp_resend_time' => self::SECONDS,
            'temporary_block_time' => self::SECONDS,
            'maximum_login_hit' => self::COUNTS,
            'temporary_login_block_time' => self::SECONDS,
        ];
    }

    /**
     * The `required` wording is the key the form itself renders in `data-required-msg`, so the server and the browser say the same
     * sentence rather than two different ones about the same empty box.
     */
    public function messages(): array
    {
        return [
            'maximum_otp_hit.required' => translate('maximum_otp_hit_is_required'),
            'otp_resend_time.required' => translate('otp_resend_time_is_required'),
            'temporary_block_time.required' => translate('temporary_Block_Time_is_required'),
            'maximum_login_hit.required' => translate('maximum_login_hit_is_required'),
            'temporary_login_block_time.required' => translate('temporary_login_block_time_is_required'),
        ];
    }
}
