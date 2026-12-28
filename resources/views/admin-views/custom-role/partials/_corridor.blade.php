{{-- The doors of a role beside each other, lit where it opens them. Expects `open`: the modules it holds. --}}
<span class="k-corridor__doors" role="img" aria-label="{{ translate('doors_that_open') }}: {{ count($open) }}">
    @foreach (\App\Services\Staff\DoorsOfTheRoles::doors() as $module => $door)
        <span @class(['k-archway', 'k-archway--small', 'is-open' => in_array($module, $open, true)]) data-k-door="{{ $module }}" data-k-tip="{{ $door['name'] }}"><x-k.icon :name="$door['icon']" :size="13" /></span>
    @endforeach
</span>
