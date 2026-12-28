@php
use App\Enums\EmailTemplateKey;
@endphp

<x-k.way>
    @foreach(EmailTemplateKey::ADMIN_EMAIL_LIST as $key=>$value)
        <x-k.way-to :href="route('admin.system-setup.email-templates.view',['admin',$value,'market' => request('market')])" :open="Request::is('admin/system-setup/email-templates/admin/'.$value)">{{ translate(str_replace('-','_',$value)) }}</x-k.way-to>
    @endforeach
</x-k.way>
