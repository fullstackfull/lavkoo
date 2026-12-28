@extends('layouts.admin.app')

@section('title', translate('approvals'))

@php
    $asked = $filters['status'] ?: 'pending';
    $standings = ['pending', 'approved', 'rejected'];
@endphp

@section('content')
    <x-k.area name="trade" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('approvals')" :subtitle="translate('maker_checker_queue_the_approver_is_never_the_requester')">
            <x-slot:actions>
                <form method="get" class="k-tray__ask">
                    <label class="visually-hidden" for="workflow">{{ translate('workflow') }}</label>
                    <select class="form-control" id="workflow" name="workflow" onchange="this.form.submit()">
                        <option value="">{{ translate('workflow') }}: {{ translate('all') }}</option>
                        @foreach ($workflows as $workflow)
                            <option value="{{ $workflow }}" {{ ($filters['workflow'] ?? '') === $workflow ? 'selected' : '' }}>{{ translate($workflow) }}</option>
                        @endforeach
                    </select>
                    <label class="visually-hidden" for="status">{{ translate('status') }}</label>
                    <select class="form-control" id="status" name="status" onchange="this.form.submit()">
                        @foreach ($standings as $one)
                            <option value="{{ $one }}" {{ $asked === $one ? 'selected' : '' }}>{{ translate($one) }}</option>
                        @endforeach
                        @if ($inbox->holdsChanges())
                            <option value="lapsed" {{ $asked === 'lapsed' ? 'selected' : '' }}>{{ translate('lapsed') }}</option>
                        @endif
                    </select>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        @if (count($requests) === 0)
            <x-k.empty scene="rings_link" :title="$asked === 'pending' ? translate('the_tray_is_empty') : translate('no_requests_in_this_view')" :text="translate('when_somebody_asks_for_a_second_person_the_request_lies_here')" />
        @else
            <div class="k-tray {{ $asked === 'pending' ? '' : 'is-answered' }}" data-k-tray>
                <aside class="k-tray__pile">
                    <h2 class="k-title">{{ $asked === 'pending' ? translate('the_papers_that_wait') : translate($asked) }} <span class="k-num">{{ method_exists($requests, 'total') ? $requests->total() : count($requests) }}</span></h2>
                    @if ($asked === 'pending')<p class="k-note">{{ translate('the_oldest_lies_on_top') }}</p>@endif
                    <ol role="tablist" aria-orientation="vertical">
                        @foreach ($requests as $req)
                            <li role="presentation">
                                <button type="button" role="tab" id="paper-of-{{ $req->id }}" aria-controls="paper-{{ $req->id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @unless ($loop->first) tabindex="-1" @endunless>
                                    <b>{{ translate($req->workflow) }}</b>
                                    <span class="k-num">@if ($req->amount !== null){{ $inbox->amountOf($req) }}@endif</span>
                                    <small>{{ $askers[$req->id] ?? $inbox->subjectOf($req) }} <time>{{ $req->created_at ? dateForItsReaders($req->created_at, 'j M, H:i') : '' }}</time></small>
                                </button>
                            </li>
                        @endforeach
                    </ol>
                    @if (method_exists($requests, 'links')) <div class="k-pager">{!! $requests->links() !!}</div> @endif
                </aside>
                <div class="k-tray__top">
                    @foreach ($requests as $req)
                        @include('admin-views.marketplace.partials._approval-paper', ['req' => $req, 'first' => $loop->first])
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
