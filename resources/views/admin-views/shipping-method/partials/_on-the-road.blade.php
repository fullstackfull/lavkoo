{{-- A way of sending while it is written: its name stands at the door it leaves from, its time on the road, its price on the sign at the end. The fields of the page are in the three slots. --}}
<div class="k-along" data-k-along>
    <div class="k-along__road" aria-hidden="true">
        <i class="k-along__door"><x-k.icon name="store" :size="20" /></i>
        <span class="k-along__days" data-k-along-days></span>
        <x-k.scene name="van" :height="64" class="k-along__van" />
        <i class="k-along__home"><x-k.icon name="home" :size="20" /></i>
    </div>
    <div class="k-along__fields">
        <div>{{ $door }}</div>
        <div>{{ $road }}</div>
        <div>{{ $sign }}</div>
    </div>
</div>
