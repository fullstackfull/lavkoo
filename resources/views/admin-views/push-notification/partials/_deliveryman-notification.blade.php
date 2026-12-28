<form action="{{route('admin.push-notification.update',['type'=>'delivery_man'])}}"
      class="k-pane k-sheet" method="post" enctype="multipart/form-data" id="push-notification-form">
    @csrf
    @include('admin-views.push-notification.partials._languages')
    @include('admin-views.push-notification.partials._road', ['stop' => 'admin-views.push-notification.partials._stop', 'prefix' => 'delivery-man', 'formId' => 'push-notification-form'])
    @include('admin-views.push-notification.partials._save-the-road')
</form>
