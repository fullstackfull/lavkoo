{{-- Where whoever guesses may go on at once: said plainly, with one button for the recommended ten minutes. The figures of the shop stay until somebody confirms. --}}
@php
    use App\Services\Identity\OneTimeCodeBlock;

    $isShort = fn (mixed $seconds): bool => (float) $seconds < OneTimeCodeBlock::SHORTEST_THAT_COUNTS;
    $written = ['otp_resend_time' => $otpResendTime];
    foreach ([['maximum_otp_hit', $maximumOtpHit, 'temporary_block_time', $temporaryBlockTime], ['maximum_login_hit', $maximumLoginHit, 'temporary_login_block_time', $temporaryLoginBlockTime]] as [$tries, $allowed, $wait, $seconds]) {
        $written[$tries] = $isShort($seconds) && (int) $allowed === 0 ? 5 : $allowed;
        $written[$wait] = $isShort($seconds) ? OneTimeCodeBlock::DEFAULT_LENGTH : $seconds;
    }
@endphp
@if ($isShort($temporaryBlockTime) || $isShort($temporaryLoginBlockTime))
    <x-k.word tone="warning" class="mb-3">
        @if ($isShort($temporaryBlockTime))<p>{{ (float) $temporaryBlockTime > 0 ? strtr(translate('after_wrong_codes_the_door_stays_shut_for_:seconds_seconds_only'), [':seconds' => $temporaryBlockTime]) : translate('after_wrong_codes_nobody_is_made_to_wait') }}</p>@endif
        @if ($isShort($temporaryLoginBlockTime))<p>{{ (float) $temporaryLoginBlockTime > 0 ? strtr(translate('after_wrong_passwords_the_door_stays_shut_for_:seconds_seconds_only'), [':seconds' => $temporaryLoginBlockTime]) : translate('after_wrong_passwords_nobody_is_made_to_wait') }}</p>@endif
        <button type="button" class="k-btn k-btn--primary k-btn--sm" data-bs-toggle="modal" data-bs-target="#k-ten-minutes">{{ translate('make_them_wait_ten_minutes') }}</button>
    </x-k.word>
    <x-k.dialog id="k-ten-minutes" size="narrow" scene="lock" :title="translate('make_whoever_guesses_wait_ten_minutes')" :lead="translate('after_too_many_wrong_tries_the_door_stays_shut_for_600_seconds')">
        <form action="{{ route('admin.system-setup.login-settings.otp-setup') }}" method="post">
            @csrf
            @foreach ($written as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <div class="modal-body"><p>{{ translate('where_not_one_wrong_try_was_allowed_five_are_allowed_then_everything_else_on_this_page_stays_as_it_is_saved') }}</p></div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('close') }}</button>
                <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('make_them_wait_ten_minutes') }}</button>
            </div>
        </form>
    </x-k.dialog>
@endif
