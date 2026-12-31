<x-k.entry :title="translate('my_page')" :heading="translate('sign_in_to_your_page')" :lead="translate('for_people_who_recommend_products_in_this_shop')" :line="translate('your_words_your_pictures_and_the_products_you_love')">
    <form action="{{ route('member.sign-in') }}" method="post">
        @csrf
        <div class="k-entry__field">
            <div class="k-entry__label"><label for="email">{{ translate('your_email') }}</label></div>
            <div class="k-entry__input"><input type="email" class="form-control" name="email" id="email" dir="ltr" maxlength="255" placeholder="name@example.com" value="{{ old('email') }}" autocomplete="username" required></div>
        </div>
        @include('web-views.member._password', ['name' => 'password', 'label' => translate('password'), 'kind' => 'current-password'])
        <button type="submit" class="k-entry__button">{{ translate('sign_in') }}</button>
    </form>
    <p class="k-entry__aside">{{ translate('forgot_your_password_ask_the_shop_for_a_new_link') }}</p>
    <x-slot:scripts>@include('web-views.member._scripts')</x-slot:scripts>
</x-k.entry>
