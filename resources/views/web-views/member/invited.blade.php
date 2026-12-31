<x-k.entry :title="translate('my_page')" :heading="$member ? translate('welcome_to_your_page') : translate('this_link_is_over')"
           :lead="$member ? translate('choose_a_password_and_you_can_sign_in') : translate('it_was_used_already_or_it_is_too_old_ask_the_shop_for_a_new_one')" :line="translate('your_words_your_pictures_and_the_products_you_love')">
    @if ($member)
        <form action="{{ route('member.accept', $word) }}" method="post">
            @csrf
            <div class="k-entry__field">
                <div class="k-entry__label"><label for="email">{{ translate('you_sign_in_with') }}</label></div>
                <div class="k-entry__input"><input type="email" class="form-control" id="email" dir="ltr" value="{{ $member->account?->email }}" autocomplete="username" readonly></div>
            </div>
            @include('web-views.member._password', ['name' => 'password', 'label' => translate('new_password'), 'kind' => 'new-password'])
            <p class="k-entry__aside">{{ translate('8_letters_or_more_with_a_big_and_a_small_letter_a_number_and_a_sign') }}</p>
            @include('web-views.member._password', ['name' => 'confirm_password', 'label' => translate('confirm_password'), 'kind' => 'new-password'])
            <button type="submit" class="k-entry__button">{{ translate('keep_my_password') }}</button>
        </form>
    @else
        <a href="{{ route('member.login') }}" class="k-entry__button k-entry__button--quiet">{{ translate('sign_in') }}</a>
    @endif
    <x-slot:scripts>@include('web-views.member._scripts')</x-slot:scripts>
</x-k.entry>
