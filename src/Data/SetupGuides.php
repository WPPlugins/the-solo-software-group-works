<?php
// src/Data/SetupGuides.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

/**
 * Step-by-step copy for the third-party connections a customer has
 * to set up in someone else's dashboard.
 *
 * Stripe and Twilio both need work done outside the CRM before the
 * credential fields mean anything, and both are the kind of thing a
 * customer does once and never again. The steps live here rather
 * than in either surface that shows them, so the wizard and the
 * Settings tab cannot drift apart.
 *
 * Each guide is:
 *   title  short heading for the disclosure
 *   intro  one line on what the connection buys them
 *   steps  ordered list, each ['text' => string, 'note' => string]
 *   link   optional ['label' => string, 'url' => string] to the
 *          provider's own docs
 *
 * Steps name what the operator clicks rather than screenshots it,
 * since provider dashboards get restyled far more often than they
 * get restructured.
 */
final class SetupGuides
{
    public const STRIPE = 'stripe';
    public const TWILIO = 'twilio';

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::STRIPE => self::stripe(),
            self::TWILIO => self::twilio(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function stripe(): array
    {
        return [
            'title' => __('How to connect Stripe', 'the-solo-software-group-works'),
            'intro' => __(
                'Stripe handles the card payment itself, so no card number ever reaches your site. You need two keys and one webhook.',
                'the-solo-software-group-works'
            ),
            'steps' => [
                [
                    'text' => __('Create a Stripe account at stripe.com and finish the business details it asks for.', 'the-solo-software-group-works'),
                    'note' => __('Payouts stay on hold until Stripe has verified your business, so start this early.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('In the Stripe dashboard, open Developers, then API keys.', 'the-solo-software-group-works'),
                    'note' => '',
                ],
                [
                    'text' => __('Copy the Publishable key and paste it above.', 'the-solo-software-group-works'),
                    'note' => __('It starts with pk_. This one is safe to expose; it identifies your account.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Reveal the Secret key, copy it, and paste it above.', 'the-solo-software-group-works'),
                    'note' => __('It starts with sk_ and is shown once. Treat it like a password: anyone holding it can charge through your account.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Still under Developers, open Webhooks and add an endpoint using the Webhook URL shown above.', 'the-solo-software-group-works'),
                    'note' => __('This is how Stripe tells your site a payment succeeded. Without it an invoice stays unpaid even after the client pays.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Subscribe that endpoint to checkout.session.completed, checkout.session.async_payment_succeeded, and charge.refunded.', 'the-solo-software-group-works'),
                    'note' => __('The async event covers slower methods like bank debits, which settle after the client leaves the page.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Open the endpoint you just made, reveal its signing secret, and paste it above.', 'the-solo-software-group-works'),
                    'note' => __('It starts with whsec_ and proves an incoming webhook really came from Stripe. Payments are ignored without it.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Send yourself a small test invoice and pay it, then confirm it lands as Paid here.', 'the-solo-software-group-works'),
                    'note' => __('Stripe test mode has its own separate keys and webhook, so test-mode keys will not take live payments.', 'the-solo-software-group-works'),
                ],
            ],
            'link' => [
                'label' => __('Stripe webhook documentation', 'the-solo-software-group-works'),
                'url'   => 'https://docs.stripe.com/webhooks',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function twilio(): array
    {
        return [
            'title' => __('How to connect Twilio', 'the-solo-software-group-works'),
            'intro' => __(
                'Twilio sends your text messages. US carriers require a verified number before delivery starts, so allow a few business days.',
                'the-solo-software-group-works'
            ),
            'steps' => [
                [
                    'text' => __('Create a Twilio account at twilio.com and add a payment method.', 'the-solo-software-group-works'),
                    'note' => __('Trial accounts can only text numbers you have verified by hand, which is not enough for client messaging.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('From the Twilio console home, copy your Account SID and Auth Token and paste them above.', 'the-solo-software-group-works'),
                    'note' => __('The SID starts with AC. The Auth Token is a password: anyone holding it can send messages billed to you.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Buy a phone number with MMS capability and paste it above.', 'the-solo-software-group-works'),
                    'note' => __('A toll-free number is the usual choice for a business. Every text to a client sends from this number.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Submit that number for toll-free verification and wait for approval.', 'the-solo-software-group-works'),
                    'note' => __('Typically three to five business days. Carriers filter or block unverified traffic, so messages may not arrive until this clears.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Open your phone number in the console, find Messaging Configuration, and set "A message comes in" to Webhook with HTTP POST.', 'the-solo-software-group-works'),
                    'note' => __('Paste the Inbound Webhook URL shown above.', 'the-solo-software-group-works'),
                ],
                [
                    'text' => __('Check the Status row above; it verifies your account and reports where the number stands.', 'the-solo-software-group-works'),
                    'note' => __('The inbound webhook is what handles STOP and HELP replies, which US carriers require you to honour.', 'the-solo-software-group-works'),
                ],
            ],
            'link' => [
                'label' => __('Twilio toll-free verification', 'the-solo-software-group-works'),
                'url'   => 'https://help.twilio.com/articles/5377174717595',
            ],
        ];
    }
}
