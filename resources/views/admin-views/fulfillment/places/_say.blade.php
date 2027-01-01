{{-- Approve, replace or refuse one place of theirs for the chosen one of ours. Expects $row, $link, $about, $decide and $sure. --}}
<div class="k-roads__say">
    @if ($link?->isApproved())
        <x-k.badge tone="success">{{ translate('mapping_status_approved') }}</x-k.badge>
    @else
        <form method="POST" action="{{ $decide }}">@csrf
            <input type="hidden" name="decision" value="approve"><input type="hidden" name="place_id" value="{{ $about['place']->id }}"><input type="hidden" name="mark" value="{{ $about['mark'] }}"><input type="hidden" name="external_id" value="{{ $row->external_id }}">@if ($about['standing'])<input type="hidden" name="replaces" value="1">@endif
            <button class="k-btn k-btn--secondary" type="submit" data-k-sure="{{ asked($sure) }}"><x-k.icon name="link" :size="16" />{{ translate($about['standing'] ? 'city_replace_with_this' : 'approve_match') }}</button>
        </form>
        @if ($link?->status?->value !== 'rejected')
            <form method="POST" action="{{ $decide }}">@csrf
                <input type="hidden" name="decision" value="refuse"><input type="hidden" name="place_id" value="{{ $about['place']->id }}"><input type="hidden" name="mark" value="{{ $about['mark'] }}"><input type="hidden" name="external_id" value="{{ $row->external_id }}">
                <button class="k-round" type="submit" aria-label="{{ translate('places_refuse') }}" title="{{ translate('places_refuse') }}"><x-k.icon name="close" :size="17" /></button>
            </form>
        @endif
    @endif
</div>
