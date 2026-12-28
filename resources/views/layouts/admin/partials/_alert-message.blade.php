<div class="alert--container k-night active">

    <div class="alert alert--message-2 alert-dismissible fade show"
         id="chatting-new-notification-check"
         role="alert">

        <a href="{{ route((is_null(auth('seller')->id()) ? 'admin' : 'vendor').'.messages.index', ['type' => 'customer']) }}"
           class="d-flex align-items-center flex-grow-1 text-decoration-none">

            <img width="28"
                 src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/chatting-notification.svg') }}"
                 alt="">

            <div class="flex-grow-1">
                <h3>{{ translate('Message') }}</h3>

                <span id="chatting-new-notification-check-message">
                    {{ translate('New_Message') }}
                </span>
            </div>

        </a>

    <button type="button"
        class="btn p-0 m-0 border-0 fs-18 text-dark text-hover-primary shadow-none position-relative chatting-notification-close"
        aria-label="{{ translate('Close') }}">
    <i class="fi fi-rr-cross-small"></i>
</button>

    </div>

    @if(config('app.mode') == 'demo')
        <div class="alert alert--message-2 alert-dismissible fade show" id="demo-reset-warning">
            <img width="28" class="align-self-start"
                 src="{{ dynamicAsset(path: 'public/assets/back-end/img/info-2.png') }}" alt="">
            <div class="flex-grow-1 w-100">
                <h3 class="title text-truncate text-wrap line-2">{{ translate('warning').'!'}}</h3>
                <span class="warning-message">
                    {{ translate('though_it_is_a_demo_site') . '. ' . translate('_our_system_automatically_reset_after_one_hour_&_that_why_you_logged_out').'.' }}
                </span>
            </div>
            <button type="button"
                    class="btn p-0 m-0 border-0 fs-18 text-dark text-hover-primary shadow-none position-relative"
                    data-dismiss="alert" aria-label="{{ translate('Close') }}">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>
    @endif

    <div class="alert alert--message-3 alert--message-for-pos border-bottom alert-dismissible fade show">
        <img width="28" src="{{ dynamicAsset(path: 'public/assets/back-end/img/warning.png') }}" alt="">
        <div class="w-0">
            <h6 class="title text-truncate text-wrap line-2">{{ translate('Warning').'!'}}</h6>
            <span class="warning-message"></span>
        </div>
        <button type="button" class="btn p-0 m-0 border-0 fs-18 text-dark text-hover-primary shadow-none position-relative"
                data-bs-dismiss="alert" aria-label="{{ translate('Close') }}">
            <i class="fi fi-rr-cross-small"></i>
        </button>
    </div>
</div>



<script>
document.addEventListener('DOMContentLoaded', function () {

    let notificationDismissed = false;

    const alertBox = document.getElementById('chatting-new-notification-check');
    const alertMessage = document.getElementById('chatting-new-notification-check-message');
    const closeButton = document.querySelector('.chatting-notification-close');
    const routeElement = document.getElementById('getChattingNewNotificationCheckRoute');

    // إغلاق التنبيه
    if (closeButton && alertBox) {
        closeButton.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            notificationDismissed = true;

            alertBox.classList.remove('active');
            alertBox.style.display = 'none';
        });
    }

    // إذا route غير موجود لا نكمل polling
    if (!routeElement) {
        return;
    }

    const route = routeElement.dataset.route;

    setInterval(function () {

        fetch(route)
            .then(response => response.json())
            .then(response => {

                if (!alertBox) {
                    return;
                }

                // إذا ما عاد في رسائل جديدة
                if (response.newMessagesExist === 0) {
                    notificationDismissed = false;
                    alertBox.classList.remove('active');
                    alertBox.style.display = 'none';
                    return;
                }

                // إذا في رسالة جديدة والمستخدم ما أغلق التنبيه
                if (
                    response.newMessagesExist !== 0 &&
                    response.message &&
                    !notificationDismissed
                ) {

                    if (alertMessage) {
                        alertMessage.innerHTML = response.message;
                    }

                    alertBox.style.display = '';
                    alertBox.classList.add('active');

                    if (typeof playAudio === 'function') {
                        playAudio();
                    }

                    setTimeout(function () {
                        alertBox.classList.remove('active');
                        alertBox.style.display = 'none';
                    }, 5000);
                }
            })
            .catch(function (error) {
                console.error('Chat notification error:', error);
            });

    }, 20000);

});
</script>