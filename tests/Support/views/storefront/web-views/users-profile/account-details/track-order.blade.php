{{--
    A stand-in for the order-wise tracking page, prepended ahead of the theme's own by `renderTheWebsiteWithTheStandInShell()`.

    The real page is the signed-in customer's parcel-tracking screen, which reads most of the settings table through the profile shell.
    What a test of WHOSE order is tracked needs from it is one thing: the id of the order the controller handed it. Printing that is also
    what makes the assertion honest -- a number the page did not print could not tell a passing test from a wrong order.
--}}
order-wise-tracking:{{ $orderDetails->id }}
