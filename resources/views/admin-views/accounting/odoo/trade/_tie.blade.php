@php
    $on = ['question' => $question->id] + $of;
    $isOurs = $question->remote_id === 0;
    $isAVariant = $question->model === 'product.product';
    // The same candidate comes once for each code that named it.
    $candidates = collect($isOurs ? $question->details['remote'] ?? [] : $question->details['candidates'] ?? [])
        ->mapWithKeys(static fn (array $one): array => [(int) ($one['id'] ?? $one['product_id'] ?? $one['category_id'] ?? $one['supplier_id'] ?? 0) => (string) ($one['name'] ?? '')])->filter(static fn (string $name, int $id): bool => $id > 0);
    $pairs = session('odoo_trade_pairs');
    $pairs = ($pairs['question'] ?? null) === $question->id ? $pairs : null;
    $mayBeMade = $isOurs || in_array($question->model, ['product.template', 'res.partner'], true);
@endphp
<div class="k-leaflet__do">
    <form method="POST" action="{{ route('admin.accounting.odoo.trade.tie', $on) }}">
        @csrf
        <input type="hidden" name="seen" value="{{ $question->fingerprint }}">
        @if ($pairs)
            <h3>{{ translate('odoo_trade_pair_help') }}</h3>
            <input type="hidden" name="target" value="{{ $pairs['target'] }}">
            @foreach ($pairs['variants'] as $variant => $name)
                <x-k.field :label="$name ?: $variant" :for="'pair-' . $variant">
                    <select class="form-control" id="pair-{{ $variant }}" name="pairs[{{ $variant }}]" required>
                        <option value="">{{ translate('odoo_trade_choose') }}</option>
                        @foreach ($pairs['lines'] as $line)<option value="{{ $line === '' ? '=' : $line }}">{{ $line === '' ? translate('odoo_trade_the_product_itself') : $line }}</option>@endforeach
                        <option value="-">{{ translate('odoo_trade_none_of_them') }}</option>
                    </select>
                </x-k.field>
            @endforeach
        @elseif ($isAVariant)
            <input type="hidden" name="target" value="{{ $question->details['product_id'] ?? 0 }}">
        @else
            <h3>{{ translate('odoo_trade_which') }}</h3>
            @if ($candidates->isNotEmpty())
                <select class="form-control" name="target" aria-label="{{ translate('odoo_trade_which') }}">
                    @foreach ($candidates as $id => $name)<option value="{{ $id }}">{{ sideBySide([$name, $id]) }}</option>@endforeach
                </select>
            @endif
            @unless ($isOurs)
                <input class="form-control" type="text" inputmode="numeric" pattern="[0-9]+" name="number" placeholder="{{ translate('odoo_trade_number_here') }}" aria-label="{{ translate('odoo_trade_number_here') }}" @required($candidates->isEmpty())>
            @endunless
        @endif
        <button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('odoo_trade_tie') }}</button>
        <small class="k-field__hint">{{ translate('odoo_trade_tie_help') }}</small>
    </form>
    <form method="POST" action="{{ route('admin.accounting.odoo.trade.decide', $on) }}">
        @csrf
        <input type="hidden" name="seen" value="{{ $question->fingerprint }}">
        @if ($mayBeMade)
            <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="answer" value="create">{{ $isOurs ? translate('odoo_trade_make_there') : ($question->model === 'res.partner' ? translate('odoo_trade_make_supplier') : translate('odoo_trade_make_here')) }}</button>
        @endif
        <button class="k-btn k-btn--ghost k-btn--sm" type="submit" name="answer" value="apart">{{ translate('odoo_trade_leave_apart') }}</button>
    </form>
</div>
