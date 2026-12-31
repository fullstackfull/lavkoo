@php($fcmCredentials = getWebConfig('fcm_credentials'))
<span id="Firebase_Configuration_Config" data-api-key="{{ $fcmCredentials['apiKey'] ?? '' }}"
      data-auth-domain="{{ $fcmCredentials['authDomain'] ?? '' }}"
      data-project-id="{{ $fcmCredentials['projectId'] ?? '' }}"
      data-storage-bucket="{{ $fcmCredentials['storageBucket'] ?? '' }}"
      data-messaging-sender-id="{{ $fcmCredentials['messagingSenderId'] ?? '' }}"
      data-app-id="{{ $fcmCredentials['appId'] ?? '' }}"
      data-measurement-id="{{ $fcmCredentials['measurementId'] ?? '' }}"
      data-csrf-token="{{ csrf_token() }}"
      data-route="{{ route('system.subscribeToTopic') }}"
      data-recaptcha-store="{{ route('g-recaptcha-response-store') }}"
      data-favicon="{{ $web_config['fav_icon']['path'] ?? '' }}"
      data-firebase-service-worker-file="{{ dynamicAsset(path: 'firebase-messaging-sw.js') }}"
      data-firebase-service-worker-scope="{{ dynamicAsset(path: 'firebase-cloud-messaging-push-scope') }}"
>
</span>


@if(!empty($fcmCredentials['apiKey']))
    @php($__kit = 'public/assets/backend/libs/firebase/')
    <script>
        window.lkMessages = (function () {
            const topics = {!! json_encode(getFCMTopicListToSubscribe()) !!};
            return {
                topics,
                logout: {!! json_encode(route('customer.auth.logout')) !!},
                files: {!! json_encode([
                    'messages' => [
                        dynamicAsset(path: $__kit . 'firebase-app-8.3.2.min.js'), dynamicAsset(path: $__kit . 'firebase-messaging-8.3.2.min.js'), dynamicAsset(path: $__kit . 'firebase-init.js'),
                        ...(getCheckAddonPublishedStatus(moduleName: 'Auction') ? [dynamicAsset(path: 'public/assets/modules/auction/js/auction-notification-listener.js')] : []),
                    ],
                    'signIn' => [dynamicAsset(path: $__kit . 'firebase-auth-8.3.2.min.js'), dynamicAsset(path: $__kit . 'firebase-auth.js')],
                ]) !!},
            };
        })();
    </script>
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/messages.js') }}" defer></script>
@endif
