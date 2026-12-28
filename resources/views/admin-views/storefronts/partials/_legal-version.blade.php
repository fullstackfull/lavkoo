{{-- One version of a paper: the sheet itself, its seal with who wrote and who approved it, and the steps that may be taken with it now. --}}
@use('App\Models\StorefrontLegalDocument')
@php
    $isRevoked = $text->revoked_at !== null;
    $tone = match (true) {
        $isRevoked => 'danger',
        $text->status === StorefrontLegalDocument::STATUS_PUBLISHED => 'success',
        $text->status === StorefrontLegalDocument::STATUS_APPROVED => 'info',
        default => 'neutral',
    };
    $isTheAuthor = (int) $text->created_by === $viewer;
    $typed = static fn (string $step): bool => old('_step') === $step . '-' . $text->id;
@endphp
<article class="k-lawversion" data-text="{{ $text->id }}" data-status="{{ $text->status }}">
    <header>
        <h3>{{ translate('version') }} <span class="k-num">{{ $text->version }}</span></h3>
        <x-k.badge :tone="$tone">{{ $isRevoked ? translate('revoked') : translate('legal_text_status_' . $text->status) }}</x-k.badge>
    </header>
    <div class="k-lawversion__parts">
        <div class="k-lawversion__sheet">
            <pre dir="auto" lang="{{ $text->locale }}" tabindex="0" aria-label="{{ translate('read_the_text') }}">{{ $text->body }}</pre>
            <span @class(['k-lawseal', 'is-set' => $text->approved_by && !$isRevoked, 'is-broken' => $isRevoked]) aria-hidden="true"><x-k.icon :name="$isRevoked ? 'close' : ($text->approved_by ? 'check' : 'hourglass')" :size="22" /></span>
        </div>
        <div>
            <dl class="k-facts k-facts--lines">
                <div><dt>{{ translate('written_by') }}</dt><dd dir="auto">{{ $nameOfPerson($text->created_by) }}</dd></div>
                <div><dt>{{ translate('approved_by') }}</dt><dd dir="auto">{{ $text->approved_by ? $nameOfPerson($text->approved_by) : translate('nobody_approved_it_yet') }}</dd></div>
                @if ($text->effective_from)
                    <div><dt>{{ translate('in_force_from') }}</dt><dd><time datetime="{{ $text->effective_from->toIso8601String() }}" title="{{ $inUtc($text->effective_from) }} UTC">{{ dateForItsReaders(date: $text->effective_from->copy()->utc(), format: 'j F Y, H:i') }}</time></dd></div>
                @endif
                <div><dt>{{ translate('fingerprint_of_the_text') }}</dt><dd dir="ltr"><code>{{ substr((string) $text->body_hash, 0, 12) }}</code></dd></div>
            </dl>

            @if ($canApprove && in_array('approve', $steps, true))
                <form class="k-lawversion__approve" method="POST" action="{{ route('admin.storefronts.legal-texts.approve', $text->id) }}">@csrf
                    <input type="hidden" name="body_hash" value="{{ $text->body_hash }}">
                    <x-k.button type="submit" variant="primary" :disabled="$isTheAuthor">{{ translate('approve_the_text') }}</x-k.button>
                    @if ($isTheAuthor)<small>{{ translate('someone_other_than_its_author_approves_a_text') }}</small>@endif
                </form>
            @endif
            @if ($canApprove && in_array('publish', $steps, true))
                <details class="k-deed" open><summary><x-k.icon name="send" :size="19" />{{ translate('publish_the_text') }}</summary>
                    <form method="POST" action="{{ route('admin.storefronts.legal-texts.publish', $text->id) }}">@csrf
                        <input type="hidden" name="_step" value="publish-{{ $text->id }}">
                        <input type="hidden" name="body_hash" value="{{ $text->body_hash }}">
                        <x-k.field :label="translate('in_force_from') . ' (UTC)'" :for="'publish-' . $text->id . '-from'" :hint="translate('leave_the_day_empty_to_publish_now')">
                            <label class="k-day k-day--field"><b class="k-day__said">{{ translate('publish_now') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" id="publish-{{ $text->id }}-from" name="effective_from" aria-label="{{ translate('in_force_from') }}" value="{{ $typed('publish') ? str_replace(' ', 'T', (string) old('effective_from')) : '' }}"></label>
                        </x-k.field>
                        <x-k.step-up :id="'publish-' . $text->id" />
                        <x-k.button type="submit" variant="primary">{{ translate('publish_the_text') }}</x-k.button>
                    </form>
                </details>
            @endif
            @if ($canWrite && in_array('edit', $steps, true))
                <details class="k-deed" @if ($typed('edit')) open @endif><summary><x-k.icon name="edit" :size="19" />{{ translate('the_text') }}</summary>
                    <form method="POST" action="{{ route('admin.storefronts.legal-texts.edit', $text->id) }}">@csrf
                        <input type="hidden" name="_step" value="edit-{{ $text->id }}">
                        <x-k.field :label="translate('the_text')" :for="'edit-' . $text->id . '-body'" :hint="$text->status === StorefrontLegalDocument::STATUS_APPROVED ? translate('editing_an_approved_text_voids_its_approval_and_you_become_its_author') : null">
                            <textarea class="form-control" id="edit-{{ $text->id }}-body" name="body" rows="12" required dir="auto">{{ $typed('edit') ? old('body') : $text->body }}</textarea>
                        </x-k.field>
                        <x-k.button type="submit" variant="primary">{{ translate('save_the_text') }}</x-k.button>
                    </form>
                </details>
            @endif
            @if ($canWrite && in_array('new_version', $steps, true))
                <form class="k-lawversion__approve" method="POST" action="{{ route('admin.storefronts.legal-texts.new-version', $text->id) }}">@csrf
                    <x-k.button type="submit" icon="copy">{{ translate('start_a_new_version') }}</x-k.button>
                </form>
            @endif
            @if ($canApprove && in_array('revoke', $steps, true))
                <details class="k-deed" @if ($typed('revoke')) open @endif><summary><x-k.icon name="undo" :size="19" />{{ translate('revoke_the_text') }}</summary>
                    <form method="POST" action="{{ route('admin.storefronts.legal-texts.revoke', $text->id) }}">@csrf
                        <input type="hidden" name="_step" value="revoke-{{ $text->id }}">
                        <x-k.field :label="translate('why_it_is_revoked')" :for="'revoke-' . $text->id . '-reason'" required>
                            <input class="form-control" id="revoke-{{ $text->id }}-reason" name="reason" required maxlength="500" value="{{ $typed('revoke') ? old('reason') : '' }}">
                        </x-k.field>
                        <x-k.step-up :id="'revoke-' . $text->id" />
                        <x-k.button type="submit" variant="danger">{{ translate('revoke_the_text') }}</x-k.button>
                    </form>
                </details>
            @endif
            @if ($canWrite && in_array('discard', $steps, true))
                <details class="k-deed" @if ($typed('discard')) open @endif><summary><x-k.icon name="archive" :size="19" />{{ translate('put_the_text_away') }}</summary>
                    <form method="POST" action="{{ route('admin.storefronts.legal-texts.discard', $text->id) }}">@csrf
                        <input type="hidden" name="_step" value="discard-{{ $text->id }}">
                        <x-k.field :label="translate('why_it_is_put_away')" :for="'discard-' . $text->id . '-reason'" required>
                            <input class="form-control" id="discard-{{ $text->id }}-reason" name="reason" required maxlength="500" value="{{ $typed('discard') ? old('reason') : '' }}">
                        </x-k.field>
                        <x-k.button type="submit" variant="danger">{{ translate('put_the_text_away') }}</x-k.button>
                    </form>
                </details>
            @endif
        </div>
    </div>
</article>
