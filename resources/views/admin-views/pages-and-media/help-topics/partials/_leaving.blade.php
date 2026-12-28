<x-k.dialog :id="'deleteModal' . $help['id']" :title="translate('want_to_delete_this_faq') . (Session::get('direction') === 'rtl' ? '؟' : '?')" size="narrow" :lead="translate('the_question_and_its_answer_are_gone_for_good_to_keep_them_turn_the_question_off')">
    <form action="{{ route('admin.helpTopic.delete') }}" method="post">
        <input type="hidden" name="id" value="{{ $help['id'] }}">
        @csrf
        <div class="modal-body"><p class="k-folio__going" dir="auto">{{ $help['question'] }}</p></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('No') }}</button>
            <button type="submit" class="btn btn-danger" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
        </div>
    </form>
</x-k.dialog>
