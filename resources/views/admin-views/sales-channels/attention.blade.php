@extends('layouts.admin.app')

@use('App\Services\MyFatoorah\SaidByMyFatoorah')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('Needs_A_Person'))

@section('content')
    @php
        $waitingIn = static fn (string $key): int => (int) ($summary['by_source'][$key] ?? 0);
        [$full, $bare] = collect($sources)->partition(static fn ($source): bool => $waitingIn($source->key) > 0 || $chosen === $source->key);
        // A reason this version does not know is shown as it came.
        $inWords = static fn (string $reason): string => ($word = $labels->dispatchReason($reason)) !== $reason ? $word : $labels->orderReason($reason);
        $factWords = ['market' => translate('attention_fact_market'), 'stopped_since' => translate('attention_fact_stopped_since'), 'ordered_at' => translate('attention_fact_ordered_at')];
    @endphp
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Needs_A_Person')" :subtitle="translate('attention_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'attention', 'attentionWaiting' => $summary['total']])

        <div class="k-trays">
            <form method="GET" action="{{ route('admin.sales-channels.attention') }}" aria-label="{{ translate('where_it_is_waiting') }}">
                <h2>{{ translate('where_it_is_waiting') }}</h2>
                <button type="submit" name="source" value="" @if ($chosen === null) aria-current="true" @endif><span>{{ translate('all') }}</span><b class="k-num">{{ $summary['total'] }}</b></button>
                @foreach ($full as $source)
                    <button type="submit" name="source" value="{{ $source->key }}" @if ($chosen === $source->key) aria-current="true" @endif><span>{{ translate($source->label()) }}</span><b class="k-num">{{ $waitingIn($source->key) }}</b></button>
                @endforeach
                @if ($bare->isNotEmpty())
                    <details>
                        <summary>{{ translate('trays_with_nothing_in_them') }} ({{ $bare->count() }})</summary>
                        @foreach ($bare as $source)<button type="submit" name="source" value="{{ $source->key }}"><span>{{ translate($source->label()) }}</span></button>@endforeach
                    </details>
                @endif
            </form>

            <div>
                {{-- The one thing a person has to understand before touching this page. --}}
                <x-k.word tone="warning">{{ translate('attention_nothing_here_is_sent_again_note') }}</x-k.word>
                @if ($summary['late'] > 0)<p class="k-trays__late"><b>{{ translate('waiting_too_long') }}: {{ $summary['late'] }}</b></p>@endif

                @forelse ($items as $item)
                    <article @class(['k-slip', 'is-late' => $item->isLate()])>
                        <header>
                            <p>{{ translate('attention_source_' . $item->source) }}@if ($item->accountId && isset($accounts[$item->accountId])), <bdi>{{ $accounts[$item->accountId] }}</bdi>@endif</p>
                            <h3>{{ $item->reason ? $inWords($item->reason) : translate('attention_state_' . $item->state) }}</h3>
                            @if ($item->detail)<p><bdi>{{ str(SaidByMyFatoorah::of($item->detail))->limit(160) }}</bdi></p>@endif
                            @if (!$item->retryable && $item->whyNotRetryable)<p class="k-slip__why">{{ translate($item->whyNotRetryable) }}</p>@endif
                        </header>
                        <dl>
                            @if ($item->reason)<div><dt>{{ translate('state') }}</dt><dd>{{ translate('attention_state_' . $item->state) }}</dd></div>@endif
                            @if ($item->reference)<div><dt>{{ translate('reference') }}</dt><dd><bdi>{{ $item->reference }}</bdi></dd></div>@endif
                            @if ($item->orderReference)<div><dt>{{ translate('order') }}</dt><dd><bdi>{{ $item->orderReference }}</bdi></dd></div>@endif
                            @foreach (array_intersect_key($factWords, $item->facts) as $code => $word)
                                <div><dt>{{ $word }}</dt><dd>{{ $code === 'market' && $item->facts[$code] ? StorefrontChoice::nameOf(country: $item->facts[$code]) : ($item->facts[$code] instanceof DateTimeInterface ? dateForItsReaders(date: $item->facts[$code], format: 'j F Y, H:i') : ($item->facts[$code] ?? translate('not_recorded'))) }}</dd></div>
                            @endforeach
                            <div><dt>{{ translate('waiting_since') }}</dt><dd>{{ $item->since ? $item->since->diffForHumans() : translate('not_recorded') }}</dd></div>
                        </dl>
                        @if ($item->reviewedBy)
                            {{-- Somebody is already on it. Said here so two people do not start over, and the operation's own state is still whatever it was. --}}
                            <p class="k-slip__seen"><x-k.icon name="eye" :size="18" />{{ translate('somebody_is_already_looking') }}: {{ translate('attention_outcome_' . $item->reviewOutcome) }}</p>
                        @elseif ($item->isLate())
                            <p class="k-slip__late">{{ translate('nobody_has_looked_at_this') }}</p>
                        @endif

                        @if ($item->allows('review') && $reviewsReady)
                            <details>
                                <summary>{{ translate('record_what_i_saw') }}</summary>
                                <form method="POST" action="{{ route('admin.sales-channels.attention.act', ['source' => $item->source, 'id' => $item->id, 'action' => 'review']) }}">@csrf
                                    {{-- WHAT THEY SAW, from a fixed list. Free text is the note; the outcome is not free text, because a word nobody can group is not a record. --}}
                                    <fieldset>
                                        <legend>{{ translate('what_did_you_see_at_the_channel') }}</legend>
                                        @foreach ($outcomes as $outcome)
                                            <label><input class="form-check-input" type="radio" name="outcome" value="{{ $outcome }}" required><span>{{ translate('attention_outcome_' . $outcome) }}</span></label>
                                        @endforeach
                                    </fieldset>
                                    <div class="k-askings">
                                        <x-k.field :label="translate('what_did_you_find_at_the_channel')" for="found-{{ $item->source }}-{{ $item->id }}" required>
                                            <input class="form-control" id="found-{{ $item->source }}-{{ $item->id }}" type="text" name="note" required maxlength="2000">
                                        </x-k.field>
                                        <x-k.field :label="translate('the_channels_own_reference_if_any')" for="proof-{{ $item->source }}-{{ $item->id }}">
                                            <input class="form-control" id="proof-{{ $item->source }}-{{ $item->id }}" type="text" name="evidence" maxlength="191">
                                        </x-k.field>
                                    </div>
                                    <label class="k-tickline" for="close-{{ $item->source }}-{{ $item->id }}"><input class="form-check-input" type="checkbox" name="close" value="1" id="close-{{ $item->source }}-{{ $item->id }}"><span>{{ translate('close_this_alert_the_operation_is_unchanged') }}</span></label>
                                    <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                                </form>
                            </details>
                        @elseif ($item->allows('review'))
                            <p>{{ translate('attention_reviews_table_not_migrated') }}</p>
                        @endif

                        @if ($item->allows('put_back'))
                            <details>
                                <summary>{{ translate('put_back_in_the_queue') }}</summary>
                                <form method="POST" action="{{ route('admin.sales-channels.attention.act', ['source' => $item->source, 'id' => $item->id, 'action' => 'put_back']) }}">@csrf
                                    <x-k.field :label="translate('why_is_it_safe_to_work_again')" for="again-{{ $item->source }}-{{ $item->id }}" required>
                                        <input class="form-control" id="again-{{ $item->source }}-{{ $item->id }}" type="text" name="note" required maxlength="1000">
                                    </x-k.field>
                                    <x-k.button type="submit" variant="primary" icon="undo">{{ translate('put_back_in_the_queue') }}</x-k.button>
                                </form>
                            </details>
                        @endif

                        @if ($item->allows('release') && $reviewsReady)
                            <details>
                                <summary>{{ translate('let_this_order_through') }}</summary>
                                <form method="POST" action="{{ route('admin.sales-channels.attention.act', ['source' => $item->source, 'id' => $item->id, 'action' => 'release']) }}">@csrf
                                    <x-k.field :label="translate('why_may_this_order_go_on')" for="on-{{ $item->source }}-{{ $item->id }}" required>
                                        <input class="form-control" id="on-{{ $item->source }}-{{ $item->id }}" type="text" name="note" required maxlength="2000">
                                    </x-k.field>
                                    <div class="k-proof"><x-k.step-up :id="'release-' . $item->source . '-' . $item->id" action="stock_release" :words="false" /></div>
                                    <x-k.button type="submit" variant="primary">{{ translate('let_this_order_through') }}</x-k.button>
                                </form>
                            </details>
                        @elseif ($item->allows('release'))
                            <p>{{ translate('attention_reviews_table_not_migrated') }}</p>
                        @endif
                    </article>
                @empty
                    <x-k.empty scene="parcel_open" :title="translate('nothing_is_waiting_for_anybody')" />
                @endforelse
                <p class="k-underword">{{ translate('attention_a_review_changes_no_operation_note') }}</p>
            </div>
        </div>
    </div>
@endsection
