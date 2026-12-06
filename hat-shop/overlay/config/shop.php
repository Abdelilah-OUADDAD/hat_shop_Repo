<?php

return [
    /*
    | Storefront languages. French is the default and the fallback: a published
    | product only needs a French name/description; other languages fall back to it.
    */
    'locales' => ['fr', 'ar', 'en'],
    'default_locale' => 'fr',
    'rtl_locales' => ['ar'],

    'currency' => 'MAD',

    /*
    | How long stock stays reserved once a customer opens checkout.
    | Never hardcode this elsewhere: always read it from here.
    */
    'reservation_ttl_minutes' => (int) env('RESERVATION_TTL_MINUTES', 15),

    // Expired checkout sessions processed per scheduler tick (each becomes its own queued job).
    'expiry_batch_size' => 200,

    // Maximum quantity of a single variant in one cart line.
    'max_cart_line_quantity' => 10,

    // Read through config so values survive `php artisan config:cache` (env() returns null there).
    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'shipping' => [
        // Used ONLY by the seeder. Replace with your real fees in the admin dashboard.
        'placeholder_fee' => 40.00,
    ],
];
