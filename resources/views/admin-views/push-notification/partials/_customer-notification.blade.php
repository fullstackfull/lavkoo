<form action="{{route('admin.push-notification.update',['type'=>'customer'])}}"
      class="k-pane k-sheet" method="post" enctype="multipart/form-data" id="push-notifications-form">
    @csrf
    @include('admin-views.push-notification.partials._languages')
    @include('admin-views.push-notification.partials._road', ['stop' => 'admin-views.push-notification.partials._stop', 'prefix' => 'customer', 'formId' => 'push-notifications-form'])
    @include('admin-views.push-notification.partials._save-the-road')
</form>
