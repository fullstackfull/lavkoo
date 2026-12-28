@extends('layouts.admin.app')

@section('title', translate('integrations'))

@section('content')
    @php
        $isOn = (bool) old('enabled', $chatwoot?->enabled);
        $road = [
            ['is' => filled($chatwoot?->base_url), 'by' => 'base_url', 'name' => translate('address_of_lynomia_chat')],
            ['is' => filled($chatwoot?->settings['account_id'] ?? null) && filled($chatwoot?->credentials), 'by' => 'account_id', 'name' => translate('account_and_its_key')],
            ['is' => filled($chatwoot?->settings['inbox_id'] ?? null), 'by' => 'inbox_id', 'name' => translate('the_whatsapp_inbox')],
        ];
        $missing = array_column(array_filter($road, static fn (array $station): bool => !$station['is']), 'name');
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('integrations')" :subtitle="translate('through_lynomia_chat_the_shop_writes_to_its_customers_on_whatsapp')">
            <x-slot:actions>
                <x-k.button variant="secondary" :href="route('admin.integrations.templates.index')">{{ translate('Template_Automations') }}</x-k.button>
                <x-k.button variant="secondary" :href="route('admin.integrations.cart-marketing.index')">{{ translate('cart_marketing') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.integrations.partials._said')

        <form method="POST" action="{{ route('admin.integrations.chatwoot.save') }}" data-k-chatroad="{{ filled($chatwoot?->credentials) ? 'has-key' : '' }}">
            @csrf
            <section class="k-sends {{ $isOn && !$missing ? 'is-lit' : '' }}">
                <span class="k-sends__mark" aria-hidden="true"><x-k.icon name="message" :size="24" /></span>
                <div class="k-sends__said">
                    <h2>{{ $missing ? translate('no_message_can_reach_whatsapp_yet') : ($isOn ? translate('messages_reach_whatsapp') : translate('everything_is_there_and_it_is_switched_off')) }}</h2>
                    <p>{{ $missing ? translate('still_missing') . ': ' . implode(translate('list_comma') . ' ', array_map(App\Services\Commerce\RuleWords::within(...), $missing)) : translate('templates_and_reminders_leave_through_this_link') }}</p>
                </div>
                <label for="chatwoot_enabled">
                    <input type="checkbox" class="k-switch" role="switch" name="enabled" value="1" id="chatwoot_enabled" {{ old('enabled', $chatwoot?->enabled) ? 'checked' : '' }}>
                    <span>{{ translate('Enable_Lynomia_Chat') }}</span>
                </label>
            </section>

            <x-k.bench>
                <div class="k-pane k-sheet">
                    <x-k.part :title="translate('where_your_lynomia_chat_stands')">
                        <x-k.field :label="translate('base_url')" for="chatwoot-address" :hint="translate('Your_Lynomia_Chat_installation_URL.')">
                            <input type="url" name="base_url" id="chatwoot-address" class="form-control" dir="ltr" placeholder="https://chat.example.com" value="{{ old('base_url', $chatwoot?->base_url) }}">
                        </x-k.field>
                    </x-k.part>
                    <x-k.part :title="translate('account_and_its_key')">
                        <div class="k-code-way k-code-way--two">
                            <x-k.field :label="translate('Account_ID')" for="chatwoot-account">
                                <input type="number" name="account_id" id="chatwoot-account" class="form-control" placeholder="1" min="1" value="{{ old('account_id', $chatwoot?->settings['account_id'] ?? '') }}">
                            </x-k.field>
                            <x-k.field :label="translate('API_Access_Token')" for="chatwoot-key">
                                <input type="password" name="api_access_token" id="chatwoot-key" class="form-control" autocomplete="new-password" placeholder="{{ $chatwoot?->credentials ? translate('leave_it_empty_to_keep_the_key') : translate('paste_the_key_here') }}">
                                <span class="k-field__hint">
                                    @if ($chatwoot?->credentials)
                                        {{ translate('API_token_is_currently_configured.') }}
                                    @else
                                        {{ translate('No_API_token_configured.') }}
                                    @endif
                                </span>
                            </x-k.field>
                        </div>
                    </x-k.part>
                    <x-k.part :title="translate('the_whatsapp_inbox')">
                        <x-k.field :label="translate('WhatsApp_Inbox_ID')" for="chatwoot-inbox" :hint="translate('Lynomia_Chat_WhatsApp_inbox_used_for_outgoing_messages.')">
                            <input type="number" name="inbox_id" id="chatwoot-inbox" class="form-control" min="1" placeholder="1" value="{{ old('inbox_id', $chatwoot?->settings['inbox_id'] ?? '') }}">
                        </x-k.field>
                    </x-k.part>
                </div>
                <x-k.save>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('Save_Lynomia_Chat_Settings') }}</button>
                </x-k.save>

                <x-slot:side>
                    <x-k.look :title="translate('the_way_of_a_message')">
                        <ol class="k-chatroad">
                            <li class="is-there"><span><x-k.icon name="store" :size="20" /></span><b><bdi>{{ getWebConfig(name: 'company_name') }}</bdi></b></li>
                            @foreach ($road as $station)
                                <li @class(['is-there' => $station['is']]) data-k-station="{{ $station['by'] }}"><span></span><b>{{ $station['name'] }}</b></li>
                            @endforeach
                            <li @class(['is-end', 'is-there' => !$missing]) data-k-station-end><span><x-k.icon name="smartphone" :size="20" /></span><b>{{ translate('whatsapp_of_the_customer') }}</b></li>
                        </ol>
                    </x-k.look>
                </x-slot:side>
            </x-k.bench>
        </form>

        <section class="k-pane k-reach k-codetrial">
            <h2>{{ translate('More_Integrations') }}</h2>
            <p>{{ translate('codes_for_signing_in_have_a_page_of_their_own') }}</p>
            <div class="k-reach__do"><x-k.button variant="secondary" :href="route('admin.zender.settings')">{{ translate('Zender_Settings') }}</x-k.button></div>
        </section>
    </div>
@endsection
