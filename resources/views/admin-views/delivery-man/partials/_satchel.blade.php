{{-- The bag the cash of the shop lies in, with notes in it as long as they have some on them. Expects `isFull`. --}}
<div class="k-satchel" aria-hidden="true">
    <svg viewBox="0 0 210 170"><path class="is-strap" d="M34 64C34 8 176 8 176 64"/>@if ($isFull)<g class="is-notes"><path d="M52 30h84v50H52z"/><path d="M74 22h84v56H74z"/><circle cx="116" cy="46" r="11"/></g>@endif<path class="is-bag" d="M20 62h170v88a14 14 0 0 1-14 14H34a14 14 0 0 1-14-14z"/><path class="is-flap" d="M14 58h182l-6 44c-2 12-10 18-22 18H42c-12 0-20-6-22-18z"/><path class="is-lock" d="M92 110h26v20a6 6 0 0 1-6 6H98a6 6 0 0 1-6-6z"/></svg>
</div>
