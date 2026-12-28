<ul class="lk-why__reasons">
    @foreach($vendorRegistrationReasons as $reason)
        <li>
            <h3>{{ $reason->title }}</h3>
            <p>{{ $reason->description }}</p>
        </li>
    @endforeach
</ul>
