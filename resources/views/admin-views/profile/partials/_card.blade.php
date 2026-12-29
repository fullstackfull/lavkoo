{{-- The card somebody hands over: who they are to those they work with. It follows what is written beside it. Expects `admin` and `markets`. --}}
@php
    use App\Services\Staff\DoorsOfTheRoles;
    use App\Services\Staff\StaffModuleAccess;

    $face = $admin['image'] ? getStorageImages(path: $admin->image_full_url, type: 'backend-profile') : null;
    $opens = array_values(array_filter(array_keys(DoorsOfTheRoles::doors()), static fn (string $door): bool => app(StaffModuleAccess::class)->somewhere(admin: $admin, permissions: [$door])));
@endphp
<div class="k-pane k-night k-mine__stage">
    <div class="k-mycard">
        <span class="k-mycard__face" aria-hidden="true"><x-k.icon name="user" :size="30" /><img data-k-mirror-picture="image" @if ($face) src="{{ $face }}" @else hidden @endif alt=""></span>
        <img class="k-mycard__mark" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt="">
        <p><b dir="auto" data-k-mirror="name"></b><span dir="auto">{{ $admin->role ? nameForItsReaders($admin->role->name) : translate('role_not_found') }}</span></p>
        <p class="k-mycard__reach"><bdi dir="ltr" data-k-mirror="phone"></bdi><bdi dir="ltr" data-k-mirror="email"></bdi></p>
    </div>
    <div class="k-mine__opens">
        <h2>{{ translate('what_opens_for_you') }}</h2>
        @include('admin-views.custom-role.partials._corridor', ['open' => $opens])
        @include('admin-views.employee.partials._markets', ['named' => true])
    </div>
</div>
