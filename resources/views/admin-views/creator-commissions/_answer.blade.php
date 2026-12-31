{{-- What a second person says to one request. Pass $asked and $me; whoever asked is told that somebody else answers. --}}
@if ($asked->requested_by === $me)
    <p class="k-asked__own">{{ translate('you_asked_for_this_so_somebody_else_answers') }}</p>
@else
    <div class="k-asked__do">
        <form method="post" action="{{ route('admin.creator-commissions.answer', $asked->id) }}">@csrf<input type="hidden" name="agrees" value="0"><button class="k-btn k-btn--ghost">{{ translate('refuse_it') }}</button></form>
        <form method="post" action="{{ route('admin.creator-commissions.answer', $asked->id) }}">@csrf<input type="hidden" name="agrees" value="1"><button class="k-btn k-btn--primary"><x-k.icon name="check" :size="16" /> {{ translate('i_agree') }}</button></form>
    </div>
@endif
