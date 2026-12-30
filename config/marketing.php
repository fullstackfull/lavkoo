<?php

/*
|--------------------------------------------------------------------------
| Marketing consent (GCC)
|--------------------------------------------------------------------------
|
| Whether a marketing message needs a recorded consent, and what the answer is for a customer who has never
| answered. Everything here is a deployment-level default; the consent rows themselves live in
| `customer_marketing_consents` and are never edited.
|
| The feature ships OFF. With `enabled` false every marketing sender behaves exactly as it did before this code
| existed: the same recipients, the same text, the same queries. Turning it on is a deliberate act.
*/

return [

    'consent' => [

        /*
        | The one switch. Off by default.
        |
        | Read with FILTER_VALIDATE_BOOLEAN, not a (bool) cast, for the reason config/fulfillment.php gives: the cast
        | turns the usual ways of writing "off" (off, no, n, disabled, 0.0) into TRUE, so a person typing one of them
        | in a hurry would switch the thing ON. Here only true, 1, on and yes mean on.
        |
        | The gate ALSO stays off until the table exists (App\Services\Marketing\MarketingConsentGate::enabled), so the
        | code can be deployed before its migration runs.
        */
        'enabled' => filter_var(env('GCC_MARKETING_CONSENT', false), FILTER_VALIDATE_BOOLEAN),

        /*
        | What a market answers for a customer who has never answered. THIS IS A SETTING BECAUSE THE LEGAL ANSWER IS
        | OPEN (Discovery Q-15: the owner has not said whether each market is opt-in or opt-out).
        |
        |   opt_in   a marketing send needs a recorded grant. No record means NO SEND.  <-- shipped default
        |   opt_out  a marketing send is allowed until a withdrawal is recorded.
        |
        | `opt_in` is the stricter of the two and it is what ships, for every market including Saudi Arabia. It does not
        | move Saudi behaviour today, because `enabled` is false: with the switch off this value is never read.
        |
        | What it means the day the switch is turned on: a Saudi customer with no consent row stops receiving marketing
        | until they consent, existing newsletter subscribers included — the carry-over question A2-13 records as open.
        | If the owner's legal answer is that Saudi is opt-out, that is ONE SETTING, not a code change:
        | GCC_MARKETING_CONSENT_POLICY_SA=opt_out.
        */
        'default_policy' => env('GCC_MARKETING_CONSENT_DEFAULT_POLICY', 'opt_in'),

        /*
        | Per-market overrides of `default_policy`. Null (the shipped value) means "use the default".
        */
        'policies' => [
            'SA' => env('GCC_MARKETING_CONSENT_POLICY_SA'),
            'AE' => env('GCC_MARKETING_CONSENT_POLICY_AE'),
            'KW' => env('GCC_MARKETING_CONSENT_POLICY_KW'),
            'QA' => env('GCC_MARKETING_CONSENT_POLICY_QA'),
            'BH' => env('GCC_MARKETING_CONSENT_POLICY_BH'),
            'OM' => env('GCC_MARKETING_CONSENT_POLICY_OM'),
        ],

        /*
        | The market of the one shop while storefronts are off, and of a subject nothing names a shop for while they are on.
        |
        | A decision recorded while storefronts were off names no shop, and is read as an answer to the shop of THIS market. So it is the
        | market the store sold in before it became six, and it is not a switch to turn once customers have answered.
        */
        'home_market' => env('GCC_MARKETING_CONSENT_HOME_MARKET', (require __DIR__ . '/home.php')['country']),

        /*
        | Whether the REGISTRATION form and the ACCOUNT PAGE ask the customer for their marketing choice (A2-13).
        |
        | Off by default, and off is today's behaviour exactly: neither form draws a field and nothing is written, so a customer's
        | experience of signing up and of their account page is unchanged. It is inert as well while `enabled` is false or the consent
        | table does not exist, so it cannot be switched on into a store that has nowhere to file the answer.
        |
        | A box speaks for every marketing message of its channel, at the shop the form was filled in at. Ticked is a yes to all of them, and
        | shown and left empty is a no to all of them, on both forms: in a market whose policy is opt_out nothing else would stop a send.
        */
        'ask_on_the_forms' => filter_var(env('GCC_MARKETING_CONSENT_ASK_ON_THE_FORMS', false), FILTER_VALIDATE_BOOLEAN),

        /*
        | Which channels those two forms ask about, in the order they are shown: by default every channel this platform has a marketing sender
        | on. Without a box nobody can agree to what is sent on a channel, and nobody can refuse it before the first message. SMS has no
        | sender, and a box for it would ask a question with no consequence.
        */
        'channels_on_the_forms' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GCC_MARKETING_CONSENT_FORM_CHANNELS', 'email,whatsapp,push')),
        ))),
    ],

    'newsletter' => [

        /*
        | Whether `php artisan newsletter:send` may send an issue of a shop's newsletter to the people on its list. Off by default, and
        | nothing else sends one and nothing schedules it.
        |
        | It needs `consent.enabled` as well: every issue carries a link that stops the next one, and while consent is not asked for nothing
        | reads what that link records. Off again is the whole reversal; the record of who was sent which issue stays.
        */
        'enabled' => filter_var(env('GCC_MARKETING_NEWSLETTER', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
