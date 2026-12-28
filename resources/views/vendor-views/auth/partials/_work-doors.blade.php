{{-- The way behind the counter: every work has a door of its own. --}}
<div class="k-entry__work" aria-hidden="true">
    @foreach (['catalog', 'orders', 'warehouse', 'marketing', 'wallet', 'star', 'settings'] as $work)<i><x-k.icon :name="$work" :size="22" /></i>@endforeach
</div>
