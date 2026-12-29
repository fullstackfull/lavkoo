@extends('layouts.admin.app')

@section('title', translate('WhatsApp_Template_Automations'))

@section('content')
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('WhatsApp_Template_Automations')" :subtitle="translate('each_approved_letter_leaves_by_itself_when_what_you_choose_happens')" />

        @include('admin-views.integrations.partials._said')

        @if ($templates->isEmpty())
            <x-k.empty scene="chat" :title="translate('No_WhatsApp_templates_found')" :text="translate('Make_sure_the_Chatwoot_WhatsApp_inbox_is_connected_and_contains_approved_templates.')">
                <x-slot:action><x-k.button variant="secondary" :href="route('admin.notification-accounts.index')">{{ App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled() ? translate('accounts_of_the_markets') : translate('messages_that_were_never_delivered') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif

        <div class="k-sendoffs">
            @foreach ($templates as $template)
                @include('admin-views.integrations.partials._letter-that-leaves', ['template' => $template, 'isOpen' => $loop->first])
            @endforeach
        </div>
    </div>
@endsection
