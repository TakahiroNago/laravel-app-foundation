<?php

namespace TakahiroNago\AppFoundation\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use TakahiroNago\AppFoundation\Contracts\HandlesStripeWebhooks;

/**
 * Verifies the Stripe signature and hands the event to the application's handler. The signing
 * secret is read from the configuration key named by `app-foundation.stripe_webhook.secret_config`
 * (`services.stripe.webhook_secret` unless the application changes it). The route must be excluded
 * from CSRF verification.
 */
class StripeWebhookController
{
    public function __invoke(Request $request, HandlesStripeWebhooks $handler): Response
    {
        $webhookSecret = config((string) config('app-foundation.stripe_webhook.secret_config'));
        if (! is_string($webhookSecret) || $webhookSecret === '') {
            abort(503, 'Stripe webhook is not configured.');
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $webhookSecret,
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            abort(400, 'Invalid Stripe webhook signature or payload.');
        }

        $handler->handleWebhook($event);

        return response('Webhook received.', 200);
    }
}
