{{-- How the keys of the providers lie in the database, and the one step that changes it. Never a key. --}}
<div class="k-plate-of-facts">
    <h3><x-k.icon name="key" :size="20" />{{ translate('the_keys_of_your_providers') }}</h3>
    <div>
        @foreach (['encrypted' => translate('stored_encrypted'), 'plain' => translate('readable_in_the_database'), 'unreadable' => translate('cannot_be_opened_any_more')] as $state => $label)
            <label for="stored_keys_{{ $state }}"><span>{{ $label }}</span><input type="text" id="stored_keys_{{ $state }}" value="{{ $storedKeys[$state] }}" readonly></label>
        @endforeach
    </div>
    @if ($storedKeys['refusal'] !== null)
        <p class="k-told k-told--bad"><x-k.icon name="alert" :size="22" /><span>{{ translate('this_shop_runs_on_an_example_app_key_it_needs_its_own_before_its_keys_can_be_encrypted') }}</span></p>
    @elseif ($storedKeys['plain'] > 0)
        <p class="k-told"><x-k.icon name="alert" :size="22" /><span>{{ translate('whoever_looks_after_the_server_can_encrypt_them_in_one_step_after_a_backup') }}: <code dir="ltr">php artisan gcc:stored-keys encrypt</code></span></p>
    @endif
    @if ($storedKeys['unreadable'] > 0)
        <p class="k-told k-told--bad"><x-k.icon name="alert" :size="22" /><span>{{ translate('type_the_keys_that_cannot_be_opened_in_again_on_their_own_pages') }}</span></p>
    @endif
</div>
