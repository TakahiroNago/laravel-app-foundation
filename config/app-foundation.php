<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Guest trial
    |--------------------------------------------------------------------------
    |
    | How many times one device may use the application before signing up.
    | Each application sets its own value in config/app-foundation.php.
    |
    */

    'guest_trial' => [
        'credit_limit' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Stripe webhook
    |--------------------------------------------------------------------------
    |
    | The configuration key that holds the signing secret of the webhook
    | endpoint. An application that keeps the secret under another key
    | names that key here.
    |
    */

    'stripe_webhook' => [
        'secret_config' => 'services.stripe.webhook_secret',
    ],

];
