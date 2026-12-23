<?php

return [
    /*
    | Billing provider: "stripe", "fake", or "auto".
    | "auto" uses Stripe when STRIPE_SECRET is set, otherwise the local fake provider.
    */
    'driver' => env('BILLING_DRIVER', 'auto'),
];
