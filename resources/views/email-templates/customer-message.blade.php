<x-letter :title="$subject ?? getWebConfig(name: 'company_name')">
    <div class="lk-mail-body">
        <x-letter.opening icon="message">{{ $subject ?? getWebConfig(name: 'company_name') }}</x-letter.opening>
        <p dir="auto">{!! nl2br(e($body)) !!}</p>
        <p>{{ translate('best_regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
