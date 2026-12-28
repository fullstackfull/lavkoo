<?php

namespace App\Traits;

use App\Mail\SendMail;
use App\Models\SocialMedia;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Mail;
use App\Services\EmailTemplateService;
use App\Services\Notification\MailAccount;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Notification\MessageIdentity;
use App\Services\Notification\NotificationAttemptLog;
use App\Services\Notification\SendsWithinABudget;
use App\Services\Notification\MessageLanguage;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontUrl;

trait EmailTemplateTrait
{
    use FileManagerTrait;

    /** The template fields an e-mail renders in the recipient's language, each read from the translation row of its own name. */
    private const TRANSLATED_TEMPLATE_FIELDS = ['title', 'body', 'footer_text', 'copyright_text', 'button_name'];

    protected function textVariableFormat(
        $value, $userName = null, $adminName = null, $vendorName = null, $shopName = null, $shopId = null,
        $deliveryManName = null, $orderId = null, $emailId = null)
    {
        $data = $value;
        if ($data) {
            $data = $userName ? str_replace("{userName}", $userName, $data) : $data;
            $data = $vendorName ? str_replace("{vendorName}", $vendorName, $data) : $data;
            $data = $adminName ? str_replace("{adminName}", $adminName, $data) : $data;
            $data = $shopName ? str_replace("{shopName}", $shopName, $data) : $data;
            $data = $shopName ? str_replace("{shopId}", $shopId, $data) : $data;
            $data = $deliveryManName ? str_replace("{deliveryManName}", $deliveryManName, $data) : $data;
            $data = $orderId ? str_replace("{orderId}", $orderId, $data) : $data;
            $data = $emailId ? str_replace("{emailId}", $emailId, $data) : $data;
        }
        return $data;
    }

    private function asWords(mixed $said): ?string
    {
        return $said === null ? null : e((string) $said);
    }

    /**
     * Sends one of the platform's e-mail templates, written in the language its recipient reads (I1-03).
     *
     * The language is chosen around the whole send, template read included, because the translation rows are filtered at QUERY time by
     * `getDefaultLanguage()`: a language chosen after the template was loaded would arrive too late to be read. A message about an order has
     * already had its language chosen by {@see \App\Services\Storefront\OrderNotificationContext}, from the order's own recipients, and
     * {@see MessageLanguage::asTheRecipientReads()} leaves that answer alone -- so every e-mail of this platform now has its language
     * decided in exactly one place, and a queued listener no longer writes in whatever language its worker happens to be in.
     */
    protected function sendingMail($sendMailTo, $userType, $templateName, $data = null): void
    {
        app(MessageLanguage::class)->asTheRecipientReads(
            userType: $userType,
            sentTo: $sendMailTo,
            callback: fn () => $this->writeAndSendMail(sendMailTo: $sendMailTo, userType: $userType, templateName: $templateName, data: $data),
        );
    }

    /**
     * The brand, the website and the year as they are when the message is WRITTEN, rather than as they were when the template row was
     * created (I1-03).
     *
     * A template row is written once, the first time its screen is opened, and read by every market and every year afterwards, so the
     * company name, the website address and the copyright year baked into the stored text went stale the moment the platform was renamed,
     * moved to another address, or simply carried on into the next January -- and a Kuwaiti customer was sent to the default market's
     * address. The three are now placeholders in the default text and are resolved here.
     *
     * The address is the market's own ({@see StorefrontUrl::of()}), which answers for the storefront in force: for a message about an order
     * that is the market the order was sold in, bound by OrderNotificationContext, and for every other message the market of the request
     * that raised it, carried to the worker by ServeInItsStorefront. The default market, and a platform with storefronts off, get the bare
     * address they have today.
     *
     * The NAME is the market's own where it has one (F-13) and the platform's otherwise, which is every market today. It is read through
     * `getWebConfig()` deliberately rather than through the brand service directly: that accessor is where a market's override is applied for
     * every one of the hundred-odd places that ask for the company name, so an e-mail cannot be signed with a name the website does not show.
     * And because the market in force here is the ORDER's (bound by OrderNotificationContext), a Kuwaiti order's confirmation is signed with
     * the Kuwaiti brand even though it is written by a worker that booted in another market.
     *
     * Text that holds none of the three is left exactly as it is, which is every template row an installation already has.
     *
     * @return array<string, string> each placeholder and what it stands for in this message
     */
    private function brandOfThisMessage(): array
    {
        return [
            '{companyName}' => (string) getWebConfig(name: 'company_name'),
            '{websiteUrl}' => app(StorefrontUrl::class)->of(url: url('/')),
            '{currentYear}' => date('Y'),
        ];
    }

    private function writeAndSendMail($sendMailTo, $userType, $templateName, $data): void
    {
        // The market's own template, where it has written one (I1-03). It answers null for the default market, for a market with no
        // template of its own, and for every market while `gcc.notifications.market_templates` is off or its migration has not run -- and
        // on null this reads the one platform row exactly as it always has. The market is the one IN FORCE, which for a message about an
        // order is the market the order was sold in (OrderNotificationContext binds it around the whole send, this read included).
        $market = app(MarketEmailTemplate::class);
        $template = $market->of(templateName: $templateName, userType: $userType)
            ?? EmailTemplate::with('translationCurrentLanguage')
                ->where(array_merge(['user_type' => $userType, 'template_name' => $templateName], $market->thePlatformsOwnRow()))
                ->first()
            ?? $this->asShipped(userType: $userType, templateName: $templateName);
        if ($template) {
            if (count($template['translationCurrentLanguage'])) {
                // Each field takes its OWN key's translation (I1-03). Two of them used to take each other's -- `footer_text` was given
                // the `copyright_text` row and `copyright_text` the `footer_text` row -- so every recipient whose language had a
                // translation was shown the copyright notice in the footer slot of the e-mail and the "contact us" line at the foot of
                // the page. The admin's own preview of the same template reads the two by their own keys, so the screen the wording is
                // approved on did not show what was sent. Written as a lookup rather than five assignments so that the field a row
                // reaches is the row's own key and cannot be anything else. The list is still a list: a translation row for a key the
                // e-mail does not render writes nothing.
                foreach ($template?->translationCurrentLanguage ?? [] as $translate) {
                    if (in_array($translate->key, self::TRANSLATED_TEMPLATE_FIELDS, true)) {
                        $template[$translate->key] = $translate->value;
                    }
                }
            }
            $this->useTheShippedWordsNobodyWroteOver(template: $template, userType: $userType, templateName: $templateName);
            $socialMedia = SocialMedia::where(['status' => 1])->get();
            // The body is markup, so what people call themselves stands in it as words and never as a link or a picture of their making.
            $template['body'] = $this->textVariableFormat(
                value: $template['body'],
                userName: $this->asWords($data['userName'] ?? null),
                adminName: $this->asWords($data['adminName'] ?? null),
                vendorName: $this->asWords($data['vendorName'] ?? null),
                shopName: $this->asWords($data['shopName'] ?? null),
                shopId: $this->asWords($data['shopId'] ?? null),
                deliveryManName: $this->asWords($data['deliveryManName'] ?? null),
                orderId: $this->asWords($data['orderId'] ?? null),
                emailId: $this->asWords($data['emailId'] ?? null)
            );
            $template['title'] = $this->textVariableFormat(
                value: $template['title'],
                userName: $data['userName'] ?? null,
                adminName: $data['adminName'] ?? null,
                vendorName: $data['vendorName'] ?? null,
                shopName: $data['shopName'] ?? null,
                deliveryManName: $data['deliveryManName'] ?? null,
                orderId: $data['orderId'] ?? null
            );
            $brand = $this->brandOfThisMessage();
            foreach (self::TRANSLATED_TEMPLATE_FIELDS as $field) {
                $text = $template[$field] ?? null;
                $template[$field] = is_string($text) && $text !== '' ? strtr($text, $brand) : $text;
            }
            $data['send-mail'] = true;
            if ($template['status'] == 1) {
                // Every attempt is stored and, where the operator has raised the budget, retried (I1-09). The catch block here used to be
                // EMPTY: a market whose mail password was wrong sent nothing and told nobody -- no row, no screen, no counter -- and the
                // platform's one retry mechanism (`$tries` on the mail listeners) could not help, because the exception never left this
                // trait for the queue to see. The exception is still swallowed, so a failed e-mail still does not fail the request that
                // raised it; what changed is that it is now written down.
                app(SendsWithinABudget::class)->send(
                    channel: NotificationAttemptLog::CHANNEL_MAIL,
                    templateKey: (string) $templateName,
                    recipientType: (string) $userType,
                    sentTo: is_string($sendMailTo) ? $sendMailTo : null,
                    send: function () use ($data, $template, $socialMedia, $sendMailTo): bool {
                        // A mail about an order is written by a queue worker, which has no storefront and no session, so every figure in it
                        // would otherwise be the platform's default currency at today's rate. The order's own record says what it was sold
                        // in; a mail that is about no order (a password reset, a registration) carries none and is written exactly as it was.
                        // And through the mail account of the market this message belongs to (I1-01), which is the market in force: the
                        // order's own for a message about an order, the dispatching request's for every other one. A market with no account
                        // of its own, and every market while the switch is off, leaves through the one account the platform has always used.
                        app(MailAccount::class)->forThisMessage(
                            callback: fn (): mixed => app(StorefrontCurrency::class)->withinOrderCurrency(
                                order: $data['order'] ?? [],
                                callback: fn (): mixed => app(StorefrontPathPrefix::class)->withLinksOfTheMarketInForce(
                                    callback: fn (): mixed => Mail::to($sendMailTo)->send(new SendMail($data, $template, $socialMedia)),
                                ),
                            ),
                        );

                        return true;
                    },
                    succeeded: static fn (mixed $answer): bool => $answer === true,
                    // Which order this e-mail is about, so a replay of the event that raised it sends one message rather than two
                    // (I1-09). An e-mail about no order -- a password reset, a registration, a one-time code -- names no business event
                    // and is never suppressed: two of those are two real requests from a customer who pressed the button twice.
                    about: MessageIdentity::aboutTheOrder(
                        order: $data['order'] ?? null,
                        orderId: isset($data['orderId']) ? (string) $data['orderId'] : null,
                        templateKey: (string) $templateName,
                    ),
                );
            }
            if (isset($data['attachmentPath'])) {
                unlink($data['attachmentPath']);
            }
        }
    }

    /**
     * A stored template keeps the English it was filled with. Until the operator writes it over or adds the recipient's language to it, the
     * recipient reads the same words in the language they chose.
     */
    private function useTheShippedWordsNobodyWroteOver(EmailTemplate $template, string $userType, string $templateName): void
    {
        if (!$template->exists || !(new EmailTemplateService)->isAsShipped(userType: $userType, templateName: $templateName, body: $template->getRawOriginal('body'))) {
            return;
        }

        $shipped = $this->asShipped(userType: $userType, templateName: $templateName);
        $written = $template->translationCurrentLanguage->pluck('key')->all();
        foreach (array_diff(['title', 'body', 'footer_text', 'copyright_text'], $written) as $field) {
            $template[$field] = $shipped?->{$field} ?? $template[$field];
        }
    }

    /**
     * A template as it is shipped, for an installation whose row of it is not written yet: the rows are written when somebody first opens the
     * templates in the panel, and until then a customer who had forgotten their password was told that a letter was sent, and none was.
     */
    private function asShipped(string $userType, string $templateName): ?EmailTemplate
    {
        $templates = new EmailTemplateService;
        if (!in_array($templateName, $templates->getEmailTemplateData(userType: $userType), true)) {
            return null;
        }

        return new EmailTemplate([
            ...$templates->getAddData(
                userType: $userType,
                templateName: $templateName,
                hideField: $templates->getHiddenField(userType: $userType, templateName: $templateName),
                title: $templates->getTitleData(userType: $userType, templateName: $templateName),
                body: $templates->getBodyData(userType: $userType, templateName: $templateName),
            ),
            'status' => 1,
            'button_content_status' => 1,
            'product_information_status' => 1,
            'order_information_status' => 1,
        ]);
    }

    /** The rows hold the English of each template: the other languages of a template are its translations. */
    public function getEmailTemplateDataForUpdate($userType): void
    {
        app(MessageLanguage::class)->write(language: 'en', callback: fn () => $this->fillTheTemplatesOf(userType: $userType));
    }

    private function fillTheTemplatesOf(string $userType): void
    {
        // The PLATFORM's own rows: a market's template is not one of the installation's templates and must be neither counted as the
        // existing row for its name nor deleted by this housekeeping (I1-03).
        $emailTemplates = EmailTemplate::where(array_merge(['user_type' => $userType], app(MarketEmailTemplate::class)->thePlatformsOwnRow()))->get();
        $emailTemplateArray = (new EmailTemplateService)->getEmailTemplateData(userType: $userType);
        foreach ($emailTemplateArray as $value) {
            $checkKey = $emailTemplates->where('template_name', $value)->first();
            if ($checkKey === null) {
                $hideField = (new EmailTemplateService)->getHiddenField(userType: $userType, templateName: $value);
                $title = (new EmailTemplateService)->getTitleData(userType: $userType, templateName: $value);
                $body = (new EmailTemplateService)->getBodyData(userType: $userType, templateName: $value);
                $addData = (new EmailTemplateService)->getAddData(userType: $userType, templateName: $value, hideField: $hideField, title: $title, body: $body);
                EmailTemplate::create($addData);
            }
        }
        foreach ($emailTemplates as $value) {
            if (!in_array($value['template_name'], $emailTemplateArray)) {
                EmailTemplate::find($value['id'])->delete();
            }
        }
    }
}
