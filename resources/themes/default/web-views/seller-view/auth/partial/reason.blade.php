<ul class="lk-reasons__list">
    @foreach($vendorRegistrationReasons as $reason)
        <li>
            <h3>{{ $reason->title }}</h3>
            <p>{{ $reason->description }}</p>
        </li>
    @endforeach
</ul>
