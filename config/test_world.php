<?php

return [
    // The one database that `world:build` and `world:empty` may write to. Empty everywhere but on a server that was set up to be a test world, and empty means refused.
    'database' => env('LAVKOO_TEST_WORLD', ''),

    // The one password of every invented account of the world. It is never written in the repository: the server that is the test world makes it up.
    'password' => env('LAVKOO_TEST_WORLD_PASSWORD', ''),

    // Where the stand-in that plays the card provider answers, and the key it signs with. Without an address the world is given no online payment.
    'payments' => ['address' => env('LAVKOO_TEST_WORLD_PAYMENTS', ''), 'key' => env('LAVKOO_TEST_WORLD_PAYMENTS_KEY', '')],
];
