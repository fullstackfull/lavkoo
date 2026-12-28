@php
    use App\Enums\EmailTemplateKey;
@endphp

<x-k.way :label="translate('letters_of_the_shop')">
    @foreach(EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST as $key=>$value)
        <x-k.way-to :href="route('admin.system-setup.email-templates.view',['delivery-man',$value,'market' => request('market')])" :open="Request::is('admin/system-setup/email-templates/delivery-man/'.$value)">{{ \App\Services\Notification\WhatALetterIsFor::nameOf(letter: $value) }}</x-k.way-to>
    @endforeach
</x-k.way>
