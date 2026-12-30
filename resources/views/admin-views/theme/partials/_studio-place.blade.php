{{-- The head of the shop's window: what is being edited, and whether it is kept. --}}
<div class="ts-context" role="group" aria-label="{{ translate('what_you_are_editing') }}">
    <span class="ts-context__dots" aria-hidden="true"></span>
    <span class="ts-context__place">
        <span class="ts-at ts-at--{{ $editable ? 'draft' : 'live' }}">{{ $editable ? translate('draft_customers_do_not_see_it') : translate('published_version_read_only') }}</span>
        @if (empty($storefrontChoices) && $marketName !== '')<span class="ts-at"><x-k.icon name="pin" :size="14" />{{ $marketName }}</span>@endif
        <span class="ts-at" id="ts-at-section" hidden></span>
        <span class="ts-at" id="ts-at-app" hidden></span>
        @if ($look['inherits'] ?? false)
            <span class="ts-at"><x-k.icon name="link" :size="14" />{{ translate('look_inherited_from_the_global_brand') }}</span>
        @endif
        @if ($channel === 'customer_app')
            <span class="ts-at ts-at--note">{{ translate('what_the_app_is_sent_drawn_here_by_the_website') }}</span>
        @endif
    </span>
    <span class="ts-at ts-at--unsaved">{{ translate('unsaved_changes') }}</span>
</div>
