{{-- An answer can be given twice: how often it still can. Expects $used, how often it was given. --}}
<p class="k-came__left"><span>{{ translate('how_often_you_may_still_answer_so') }}: <b class="k-num">{{ max(0, 2 - $used) }}</b></span>@foreach ([0, 1] as $time)<i aria-hidden="true" @class(['is-used' => $time < $used])></i>@endforeach</p>
