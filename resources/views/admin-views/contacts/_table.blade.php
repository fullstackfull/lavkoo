{{-- The letters, those of one day together. Expects `contacts` and `answered`, what of them was asked for. --}}
@php use Illuminate\Support\Str; @endphp
@if ($contacts->isEmpty())
    @if (requestString('searchValue') !== '' || $answered)
        <x-k.empty scene="search_none" :title="translate('no_letter_like_that')" :text="translate('no_letter_like_that_try')">
            <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.contact.list') }}">{{ translate('show_every_letter') }}</a></x-slot:action>
        </x-k.empty>
    @else
        <x-k.empty scene="chat" :title="translate('no_letter_has_come_yet')" :text="translate('no_letter_has_come_yet_says')" />
    @endif
@else
    @foreach ($contacts->getCollection()->chunkWhile(fn ($letter, $key, $day) => $letter['created_at']?->toDateString() === $day->last()['created_at']?->toDateString()) as $day)
        @php $date = $day->first()['created_at']; @endphp
        <section class="k-letters__day">
            <h2>@if ($date)<time datetime="{{ $date->toDateString() }}">{{ $date->isToday() ? translate('today') : ($date->isYesterday() ? translate('yesterday') : dateForItsReaders($date, $date->isCurrentYear() ? 'l j F' : 'l j F Y')) }}</time>@endif</h2>
            <ol>
                @foreach ($day as $contact)
                    <li class="k-letters__one {{ $contact['seen'] ? '' : 'is-new' }}">
                        @include('admin-views.contacts.partials._envelope', ['isSeen' => $contact['seen']])
                        <p class="k-letters__who"><b><bdi>{{ $contact['name'] }}</bdi></b><bdi>{{ $contact['email'] ?: $contact['mobile_number'] }}</bdi></p>
                        <a class="k-letters__words" href="{{ route('admin.contact.view', $contact->id) }}">
                            <b dir="auto">{{ $contact['subject'] ?: translate('no_subject') }}</b>
                            <span dir="auto">{{ Str::limit(Str::squish((string) $contact['message']), 150) }}</span>
                            @unless ($contact['seen'])<span class="visually-hidden">{{ translate('letter_not_read') }}</span>@endunless
                        </a>
                        <p class="k-letters__when">
                            @if ($contact['created_at'])<time datetime="{{ $contact['created_at']->toIso8601String() }}">{{ dateForItsReaders($contact['created_at'], 'g:i A') }}</time>@endif
                            @if (filled($contact['reply']))<span><x-k.icon name="check" :size="15" /> {{ translate('letters_answered') }}</span>@endif
                        </p>
                        <button type="button" class="k-round k-letters__drop delete delete-data-without-form" data-id="{{ $contact['id'] }}" data-action="{{ route('admin.contact.delete') }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }} {{ $contact['subject'] }}"><x-k.icon name="trash" :size="17" /></button>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
    @if ($contacts->hasPages())<div class="k-letters__pages">{{ $contacts->appends(request()->except('page'))->links() }}</div>@endif
@endif
