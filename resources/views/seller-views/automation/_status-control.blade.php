{{-- A rule the platform stopped gets no resume control, because the server refuses one: the shop is led to the support instead. --}}
@php($statusUrl = \App\Services\SellerCenter\Shell::route('seller.automation.status', $rule['id']))

@if ($rule['stopped_by_marketplace'])
    @if ($helpUrl = \App\Services\SellerCenter\Shell::route('seller.help'))
        <a class="k-btn k-btn--secondary k-btn--sm" href="{{ $helpUrl }}">{{ translate('contact_support') }}</a>
    @endif
@elseif ($statusUrl)
    <form method="POST" action="{{ $statusUrl }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="status" value="{{ $rule['status'] === 'active' ? 'paused' : 'active' }}">
        <button type="submit" class="k-btn k-btn--{{ $rule['status'] === 'active' ? 'ghost' : 'secondary' }} k-btn--sm">
            <x-k.icon :name="$rule['status'] === 'active' ? 'pause' : 'play'" :size="15" />
            {{ $rule['status'] === 'active' ? translate('pause') : ($rule['may_resume'] ? translate('resume') : translate('activate')) }}
        </button>
    </form>
@endif
