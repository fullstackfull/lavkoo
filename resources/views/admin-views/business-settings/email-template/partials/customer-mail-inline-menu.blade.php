@php
    use App\Enums\EmailTemplateKey;
@endphp

<x-k.way :label="translate('letters_of_the_shop')">
    @foreach(EmailTemplateKey::CUSTOMER_EMAIL_LIST as $key=>$value)
        <x-k.way-to :href="route('admin.system-setup.email-templates.view',['customer',$value,'market' => request('market')])" :open="Request::is('admin/system-setup/email-templates/customer/'.$value)">{{ \App\Services\Notification\WhatALetterIsFor::nameOf(letter: $value) }}</x-k.way-to>
    @endforeach
</x-k.way>
