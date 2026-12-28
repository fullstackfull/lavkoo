@props(['kind' => 'plain', 'title' => null])
{{-- Said beside what it is about, and it stays. kind: plain | good | warning | wrong. What is said once and goes: lk.say(). --}}
<div {{ $attributes->class(['lk-notice', "is-{$kind}"]) }} @if ($kind === 'wrong') role="alert" @endif>
    <x-lk.icon :name="['good' => 'check-circle', 'warning' => 'alert', 'wrong' => 'close-circle'][$kind] ?? 'info'" />
    <div>@if ($title)<strong class="lk-notice__title">{{ $title }}</strong>@endif{{ $slot }}</div>
</div>
