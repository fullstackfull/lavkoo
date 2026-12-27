@php($companyName = getWebConfig(name: 'company_name'))
<x-letter :title="$data['title']">
    <div class="lk-mail-body">
        <x-letter.opening icon="download">{{ $data['title'] }}</x-letter.opening>
        <p>{{ translate('hi') }} {{ $data['order']->customer['f_name'] }}</p>
        <p>{{ translate('thank_you_for_choosing_') . $companyName . '! ' . translate('your_digital_product_is_ready_for_download') . '.' }}</p>
        @include('admin-views.business-settings.email-template.partials-design.download-details', ['template' => ['order_information_status' => 1]])
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
