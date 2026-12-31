<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * EVERY MARKETING E-MAIL THIS APPLICATION SENDS CARRIES A SIGNED UNSUBSCRIBE LINK (I1-09, axis-i:187).
 *
 * The criterion is universally quantified, and until this file existed the word `every` was carried by a count: there
 * was exactly ONE marketing e-mail, the abandoned-cart reminder, and the criterion's own note said that `the
 * caller-list scan would turn red if a second one were added`. **That was measured on 2026-12-18 and it is not so.**
 * The scan in question, `NecessaryNotificationsTest::test_only_the_marketing_senders_consult_the_consent_gate`, pins
 * the files that mention `MarketingConsentGate` to an exact list -- so it turns red for a new sender that ASKS THE
 * GATE, and stays green for a new marketing e-mail that asks nothing and carries no unsubscribe link, which is the
 * failure the criterion is about. So `every` is held here by a census instead of by arithmetic, and the second
 * marketing e-mail, the newsletter, was added to it with the sender.
 *
 * HOW A MARKETING E-MAIL IS TOLD FROM A NECESSARY ONE. Not mechanically: it is a judgement about what the message is
 * for, and a wrong one is the way round this file, so each mailable carries the reason it was classified by and a new
 * one fails the first case until somebody writes that reason down. What IS mechanical is the consequence: a mailable
 * classified marketing must take an `unsubscribeUrl` and its view must render it, and a mailable that takes one must
 * be classified marketing -- nothing transactional carries an unsubscribe link, so a message that has one and is filed
 * as necessary is a misfiling and not a design.
 *
 * WHAT THIS DOES NOT COVER, and both are covered elsewhere: that the link WORKS (`MarketingUnsubscribeLinkTest`, 20
 * cases over the real route, the signature, the purpose and the market), and that the message is not sent at all to
 * somebody who has withdrawn (`AbandonedCartConsentTest`, `CartMarketingConsentTest`, `TheNewsletterSenderTest`). A send
 * over WhatsApp is not an e-mail and is outside this: it is refused without the link, which
 * `AWhatsAppMarketingMessageCarriesAWayOutTest` drives.
 */
class EveryMarketingEmailCarriesAnUnsubscribeLinkTest extends TestCase
{
    private const MARKETING = 'marketing';

    private const NECESSARY = 'necessary';

    /**
     * Every mailable of `app/Mail`, what it is, and why.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const MAILABLES = [
        'AbandonedCartReminderMail' => [
            self::MARKETING,
            'A cart nobody paid for, reminded on a schedule the customer did not ask for.',
        ],
        'AddFundToWallet' => [
            self::NECESSARY,
            'Confirms money the customer has just put into their own wallet, through AddFundToWalletEvent.',
        ],
        'BackInStockMail' => [
            self::NECESSARY,
            'Answers a customer who asked to be told once this very product is there again, and is sent once for that asking.',
        ],
        'CustomerRegistrationMail' => [
            self::NECESSARY,
            'Answers the account the person has just created, with the credentials of the account itself.',
        ],
        'CustomerStatusUpdateMail' => [
            self::NECESSARY,
            'Tells a customer that an operator has blocked or unblocked their account, which they cannot discover otherwise.',
        ],
        'DeliverymanPasswordResetMail' => [
            self::NECESSARY,
            'Carries a password-reset code a courier asked for. Silencing it would lock them out of their own account.',
        ],
        'DigitalProductDownloadMail' => [
            self::NECESSARY,
            'Delivers a digital product that has been paid for. It is the goods, not an advertisement for them.',
        ],
        'DigitalProductOtpVerificationMail' => [
            self::NECESSARY,
            'Carries the one-time code that opens a paid download, and is one of the two security-critical messages.',
        ],
        'EmailVerification' => [
            self::NECESSARY,
            'Verifies the address the person has just typed, so it is the step that decides whether any later mail may be sent at all.',
        ],
        'LowShelvesMail' => [
            self::NECESSARY,
            'Tells whoever orders the goods of the shop which of its own products are running low. No customer ever gets it.',
        ],
        'MaintenanceModeStartEmail' => [
            self::NECESSARY,
            'A service notice that the shop is going down, sent because the reader is about to find the site shut rather than to sell them anything.',
        ],
        'NewsletterMail' => [
            self::MARKETING,
            "An issue of a shop's newsletter, sent to its list to bring the reader back to the shop.",
        ],
        'OrderNewsMail' => [
            self::NECESSARY,
            'Tells the buyer that their own order left, arrived or was cancelled, or that its money was given back.',
        ],
        'OrderPlaced' => [
            self::NECESSARY,
            'Confirms an order the customer has just placed, and is the record they keep of it.',
        ],
        'OrderReceivedNotifySeller' => [
            self::NECESSARY,
            'Tells a seller that an order of theirs has arrived, which is the work they are waiting for.',
        ],
        'PasswordResetMail' => [
            self::NECESSARY,
            'Carries a password-reset code the customer asked for, and is the other security-critical message.',
        ],
        'PriceDropMail' => [
            self::MARKETING,
            'Tells somebody who agreed to offers that a product on their wish list costs less, to bring them back to buy it.',
        ],
        'ReviewInvitationMail' => [
            self::MARKETING,
            'Invites somebody who agreed to offers to write about what they bought. The order is finished and nobody asked for it.',
        ],
        'SendMail' => [
            self::NECESSARY,
            'The generic template mailer the transactional listeners send through: order status, refund and payment messages.',
        ],
        'TestEmailSender' => [
            self::NECESSARY,
            "An operator's own test of the mail configuration, sent to the address they type into the panel and to nobody else.",
        ],
        'VendorRegistrationMail' => [
            self::NECESSARY,
            "Answers a seller's own application to sell here.",
        ],
    ];

    public function test_every_mailable_in_the_tree_is_classified_with_a_reason(): void
    {
        $inTheTree = [];

        foreach (glob(base_path('app/Mail/*.php')) ?: [] as $file) {
            $inTheTree[] = basename($file, '.php');
        }

        sort($inTheTree);
        $classified = array_keys(self::MAILABLES);
        sort($classified);

        $this->assertSame(
            $classified,
            $inTheTree,
            "A mailable has been added to or removed from app/Mail and this census has not been told. CLASSIFY IT: a message "
            . "sent because the reader did something (an order, a code they asked for, goods they paid for) is necessary; a message "
            . "sent on a schedule or a list, to sell something, is marketing AND MUST CARRY AN UNSUBSCRIBE LINK. Write the reason "
            . "into MAILABLES in this file -- the reason is the judgement, and it is the part no test can make.",
        );

        foreach (self::MAILABLES as $name => [$class, $reason]) {
            $this->assertContains($class, [self::MARKETING, self::NECESSARY], $name . ' is classified as neither');
            $this->assertGreaterThan(
                40,
                strlen($reason),
                $name . ' is classified with no reason worth reading. A one-word reason is how a marketing message gets filed as '
                . 'necessary, so say what the message is FOR.',
            );
            $this->assertStringEndsWith('.', $reason, $name . "'s reason is not a sentence");
        }
    }

    public function test_every_marketing_mailable_takes_an_unsubscribe_url_and_renders_it(): void
    {
        $marketing = array_keys(array_filter(self::MAILABLES, fn (array $row): bool => $row[0] === self::MARKETING));

        $this->assertNotSame([], $marketing, 'no mailable is classified marketing at all, so this case would pass vacuously. If a '
            . 'marketing e-mail was removed, the criterion it carries (axis-i:187) has to be re-read, not left green.');

        foreach ($marketing as $name) {
            $source = (string) file_get_contents(base_path('app/Mail/' . $name . '.php'));

            $this->assertMatchesRegularExpression(
                '/\$unsubscribeUrl\b/',
                $source,
                $name . ' is a marketing e-mail and its constructor takes no $unsubscribeUrl, so there is nothing for the template '
                . 'to render. The link is built by App\Services\Marketing\MarketingUnsubscribeLink and handed in by the sender.',
            );

            $this->assertSame(
                1,
                preg_match("/->view\(\s*'([a-z0-9._-]+)'/i", $source, $view),
                $name . ' builds no view this case can read, so it cannot be shown to render the link. If the mailable renders '
                . 'markdown or HTML another way, teach this case that shape rather than dropping the assertion.',
            );

            $template = base_path('resources/views/' . str_replace('.', '/', $view[1]) . '.blade.php');

            $this->assertFileExists($template, $name . ' renders a view that is not in the tree: ' . $view[1]);

            $this->assertStringContainsString(
                'unsubscribeUrl',
                $this->templateWithItsPartials($template),
                $name . ' takes an $unsubscribeUrl and its template ' . $view[1] . ' never renders it, so every message it sends '
                . 'carries no way out. The reminder renders it inside an @if at column 0, because an indented directive puts its '
                . 'own whitespace into a footer that is meant to be unchanged with the feature off.',
            );
        }
    }

    /** The closing words two letters share stand in a partial of their own, so what a template includes is read with it. */
    private function templateWithItsPartials(string $template): string
    {
        $source = (string) file_get_contents($template);
        preg_match_all("/@include\(\s*'([a-z0-9._-]+)'/i", $source, $included);

        return $source . implode('', array_map(
            static fn (string $partial): string => (string) file_get_contents(base_path('resources/views/' . str_replace('.', '/', $partial) . '.blade.php')),
            $included[1],
        ));
    }

    public function test_no_necessary_mailable_carries_an_unsubscribe_url(): void
    {
        foreach (self::MAILABLES as $name => [$class, $reason]) {
            if ($class !== self::NECESSARY) {
                continue;
            }

            $source = (string) file_get_contents(base_path('app/Mail/' . $name . '.php'));

            $this->assertDoesNotMatchRegularExpression(
                '/\$unsubscribeUrl\b/',
                $source,
                $name . ' is filed as a necessary message and it carries an unsubscribe link. Nothing transactional carries one -- a '
                . 'person cannot opt out of the code that opens their own account -- so either the classification is wrong and this is '
                . 'a marketing e-mail, or a link was added to a message that should not offer one. The reason on file reads: ' . $reason,
            );
        }
    }
}
