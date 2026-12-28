{{-- What is asked before a language becomes the first one, or goes. --}}
@foreach($languageList as $key => $language)
    <x-k.dialog :id="'languageDefaultModal' . $language['id']" :title="translate('open_the_shop_in_it') . ': ' . $language['name']" :lead="translate('a_visitor_who_has_not_chosen_a_language_sees_the_shop_in') . ' ' . $language['name'] . '.'" scene="door">
        <form action="{{ route('admin.system-setup.language.update-default-status') }}" method="post" class="modal-footer">
            @csrf
            <input type="hidden" name="code" value="{{ $language['code'] }}">
            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('leave_it') }}</button>
            <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('open_the_shop_in_it') }}</button>
        </form>
    </x-k.dialog>
    <x-k.dialog :id="'languageDeleteModal' . $language['id']" :title="translate('delete_the_language') . ': ' . $language['name']" :lead="translate('all_its_translated_texts_are_deleted_with_it_and_cannot_be_brought_back')" scene="candle_out">
        <form action="{{ route('admin.system-setup.language.delete', [$language['code']]) }}" method="post" class="modal-footer">
            @csrf
            <input type="hidden" name="id" value="{{ $language['id'] }}">
            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('keep_it') }}</button>
            <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
        </form>
    </x-k.dialog>
@endforeach
