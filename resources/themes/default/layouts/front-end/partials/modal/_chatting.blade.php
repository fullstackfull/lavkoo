<div class="modal fade lk-rises" id="chatting_modal" tabindex="-1" role="dialog" aria-labelledby="chatting_modal_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <form action="{{route('messages')}}" method="post" id="seller-chat-form">
                @csrf
                <input type="hidden" name="vendor_id" value="{{ isset($user_type) && $user_type == 'admin' ? 0 : $seller->id }}">
                <div class="lk-window__head">
                    <div><h2 class="lk-window__title" id="chatting_modal_title">
                        @if (isset($seller) && isset($user_type) && $user_type == 'admin')
                            {{ translate('send_message_to') }} <bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi>
                        @elseif (isset($seller) && isset($user_type) && $user_type == 'seller')
                            {{ translate('send_message_to') }} <bdi>{{ $seller->shop['name'] }}</bdi>
                        @endif
                    </h2></div>
                    <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
                </div>
                <div class="lk-window__body">
                    <x-lk.field :label="translate('your_message')" for="seller-chat-message">
                        <textarea name="message" id="seller-chat-message" rows="4" required placeholder="{{ translate('write_here') }}"></textarea>
                    </x-lk.field>
                </div>
                <div class="lk-window__foot">
                    <a href="{{ route('chat', ['type' => 'vendor']) }}" class="lk-btn is-text">{{ translate('go_to_chatbox') }}</a>
                    <button type="submit" class="lk-btn is-main"><x-lk.icon name="send" directional />{{ translate('send') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
