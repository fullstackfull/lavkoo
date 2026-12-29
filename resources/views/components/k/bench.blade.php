{{-- What is being made at one side, and at the other what it will look like for the person it is for (slot `side`), which follows every key: see data-k-mirror in forms.js. --}}
<div {{ $attributes->merge(['class' => 'k-bench']) }} data-k-bench>
    <div class="k-bench__parts">
        <div class="k-bench__work">{{ $slot }}</div>
        <aside class="k-bench__side">{{ $side }}</aside>
    </div>
</div>
