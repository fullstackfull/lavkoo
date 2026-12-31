{{-- The pages of the commission. Pass $at: money, rules, lines or statements. While it is off only the first is there. --}}
@if (app(\App\Services\Profiles\Commission\CommissionStage::class)->isOn())
    <x-k.tabs :items="[
        ['label' => translate('what_is_owed'), 'href' => route('admin.creator-commissions.index'), 'active' => $at === 'money'],
        ['label' => translate('agreements'), 'href' => route('admin.creator-commissions.rules.index'), 'active' => $at === 'rules'],
        ['label' => translate('what_each_order_earned'), 'href' => route('admin.creator-commissions.lines.index'), 'active' => $at === 'lines'],
        ['label' => translate('statements'), 'href' => route('admin.creator-commissions.statements.index'), 'active' => $at === 'statements'],
    ]" />
@endif
@if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
