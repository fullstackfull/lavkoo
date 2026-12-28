{{-- What the platform said about a product it sent back. Expects `said`, what App\Services\Catalog\WhyItCameBack knows of it. --}}
<span class="k-why">
    <x-k.icon name="undo" :size="15" />
    <span>
        <b>{{ $said['mayBeMended'] ? translate('needs_changes') : translate('sent_back_to_you') }}@if ($said['reasons'] || $said['note']):@endif</b>
        @if ($said['reasons']){{ implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_map(static fn (string $reason): string => translate($reason), $said['reasons'])) }}@endif
        @if ($said['note'])<q dir="auto">{{ $said['note'] }}</q>@endif
        @if (!$said['reasons'] && !$said['note']){{ translate('the_platform_wrote_no_reason') }}@endif
    </span>
</span>
