<?php

namespace App\Services;

use App\Enums\EmailTemplateKey;
use App\Models\EmailTemplate;
use App\Services\Notification\LetterLook;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Notification\MessageLanguage;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\FileManagerTrait;

class EmailTemplateService
{
    use FileManagerTrait;

    private const SAYS_WHERE_THE_SHOP_IS = [
        EmailTemplateKey::REGISTRATION, EmailTemplateKey::REGISTRATION_APPROVED, EmailTemplateKey::REGISTRATION_DENIED,
        EmailTemplateKey::ACCOUNT_ACTIVATION, EmailTemplateKey::ACCOUNT_SUSPENDED, EmailTemplateKey::ACCOUNT_UNBLOCK, EmailTemplateKey::ACCOUNT_BLOCK,
    ];

    /**
     * The first twelve signs of the sha1 of what the rows were filled with before the words were kept in the language files. The name and the address of the shop and the year stood in them written
     * out; they are counted here as the placeholders they are today.
     */
    private const SHIPPED_BEFORE = [
        'title' => [
            'ab7971a532a9', 'd506e21debdb', '79a512a0c87e', 'c3525a14713c', '57dba99e922e', 'aef7e434b0ff', '973379edc2df',
            '2cb7302ae16f', '8150e384faa2', '73880a92adee', 'c379747e4a20', '2d49ac65015d', '376e0912ad11', 'f7c6c03c49ae',
            '71bd6eb5237f',
        ],
        'body' => [
            '428c7699731d', '3cdd71c0e3eb', '32658ad36dc4', '38888c1618e6', 'd4de07324558', '24825b329b51', '6d92ee8babb6',
            '13603f5ca94c', '7c6f73e5df80', '442955f41285', 'b18fc1a966ee', 'e1948059f8f9', '9c944bdf51fa', 'cc47d25cc5bd',
            'b43a85ad1a84', '0a8aeabaedc8', '79d3790e2fed', 'e4b66405f11c', 'd5512e5ffd03', 'dc10e67a3724', '663aad3eb2f2',
            'b808b735a7bf', 'f1f0492b9faf',
        ],
        'footer_text' => ['724609137053', '09267093516e', '03c9f308a45f', 'd0772a165857', '0ebc03a4edc4'],
        'copyright_text' => ['a6bc7d4869f4', '70674e1b8529', 'a541ebffd1a8', '70b5179ffb3e', '276740f1ab22'],
    ];

    public function getEmailTemplateData($userType): array
    {
        $admin = EmailTemplateKey::ADMIN_EMAIL_LIST;
        $vendor = EmailTemplateKey::VENDOR_EMAIL_LIST;
        $customer = EmailTemplateKey::CUSTOMER_EMAIL_LIST;
        $deliveryMan = EmailTemplateKey::DELIVERY_MAN_EMAIL_LIST;

        return match ($userType) {
            'admin' => $admin,
            'customer' => $customer,
            'vendor' => $vendor,
            'delivery-man' => $deliveryMan,
        };
    }

    public function getHiddenField(string $userType, string $templateName): array|null
    {

        $hiddenData = [
            EmailTemplateKey::REGISTRATION => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::REGISTRATION_VERIFICATION => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::REGISTRATION_FROM_POS => array('product_information', 'order_information', 'button_url', 'button_content_status', 'banner_image'),
            EmailTemplateKey::REGISTRATION_APPROVED => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::REGISTRATION_DENIED => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ACCOUNT_ACTIVATION => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ACCOUNT_SUSPENDED => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ACCOUNT_UNBLOCK => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ACCOUNT_BLOCK => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => array('product_information', 'button_content', 'banner_image'),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ORDER_PLACE => array('icon', 'product_information', 'banner_image'),
            EmailTemplateKey::ORDER_DELIVERED => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::FORGET_PASSWORD => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ORDER_RECEIVED => array('icon', 'product_information', 'button_content', 'banner_image'),
            EmailTemplateKey::ADD_FUND_TO_WALLET => array('product_information', 'order_information', 'button_content', 'banner_image'),
            EmailTemplateKey::RESET_PASSWORD_VERIFICATION => array('product_information', 'order_information', 'button_content', 'banner_image'),


        ];
        return $hiddenData[$templateName];
    }

    /**
     * The row a template is created as. Its text names the brand, the website and the year with PLACEHOLDERS (I1-03): a default template
     * may not carry a market-specific company name or URL, because the row is written once -- the first time the screen is opened -- and
     * then read by every market and every year afterwards. It used to bake `getWebConfig('company_name')`, `url('/')` and `date('Y')` into
     * the stored text, so a platform that was renamed, moved or simply still running the next January went on sending the old facts, and a
     * Kuwaiti customer was sent to the default market's address. `{companyName}`, `{websiteUrl}` and `{currentYear}` are resolved when the
     * message is written, by {@see \App\Traits\EmailTemplateTrait::sendingMail()}, in the market the message belongs to.
     */
    public function getAddData(string $userType, string $templateName, array|null $hideField, string $title, string $body): array
    {
        return [
            'template_name' => $templateName,
            'user_type' => $userType,
            'template_design_name' => $templateName,
            'title' => $title,
            'body' => $body,
            'hide_field' => $hideField,
            'copyright_text' => translate('Copyright') . ' {currentYear} {companyName}. ' . translate('all_right_reserved') . '.',
            'footer_text' => translate('please_contact_us_for_any_queries') . (LetterLook::direction() === 'rtl' ? '،' : ',') . translate('_we_are_always_happy_to_help') . '.',
        ];
    }

    public function getUpdateData(object $request, $template): array
    {
        $result = [
            'title' => $request['title']['en'],
            'body' => $request['body']['en'],
            'button_name' => $request['button_name']['en'] ?? null,
            'button_url' => $request['button_url'],
            'footer_text' => $request['footer_text']['en'],
            'copyright_text' => $request['copyright_text']['en'],
            'pages' => $request['pages'] ? array_keys($request['pages']) : null,
            'social_media' => $request['social_media'] ? array_keys($request['social_media']) : null,
            'button_content_status' => $request->get('button_content_status', 0),
            'product_information_status' => $request->get('product_information_status', 0),
            'order_information_status' => $request->get('order_information_status', 0),
        ];

        if ($request['image']) {
            $result['image'] = $this->update(dir: 'email-template/', oldImage: $template['image'], format: 'webp', image: $request->file('image'));
        }

        if ($request['icon']) {
            $result['image'] =  $this->update(dir: 'email-template/', oldImage: $template['image'], format: 'webp', image: $request->file('icon'));
        }

        if ($request['logo']) {
            $result['logo'] =  $this->update(dir: 'email-template/', oldImage: $template['logo'], format: 'webp', image: $request->file('logo'));
        }

        if ($request['banner_image']) {
            $result['banner_image'] =  $this->update(dir: 'email-template/', oldImage: $template['banner_image'], format: 'webp', image: $request->file('banner_image'));
        }

        return $result;
    }

    public function getTitleData(string $userType, $templateName): string
    {
        return match ($templateName) {
            EmailTemplateKey::REGISTRATION => translate('mail_title_registration'),
            EmailTemplateKey::REGISTRATION_VERIFICATION => translate('mail_title_registration_verification'),
            EmailTemplateKey::REGISTRATION_FROM_POS => translate('mail_title_registration_from_pos'),
            EmailTemplateKey::REGISTRATION_APPROVED => translate('mail_title_registration_approved'),
            EmailTemplateKey::REGISTRATION_DENIED => translate('mail_title_registration_denied'),
            EmailTemplateKey::ACCOUNT_ACTIVATION => translate('mail_title_account_activation'),
            EmailTemplateKey::ACCOUNT_SUSPENDED => translate('mail_title_account_suspended'),
            EmailTemplateKey::ACCOUNT_UNBLOCK => translate('mail_title_account_unblock'),
            EmailTemplateKey::ACCOUNT_BLOCK => translate('mail_title_account_block'),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => translate('mail_title_digital_product_download'),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => translate('mail_title_digital_product_otp'),
            EmailTemplateKey::ORDER_PLACE => translate('mail_title_order_place'),
            EmailTemplateKey::FORGET_PASSWORD => translate('mail_title_forgot_password'),
            EmailTemplateKey::ORDER_RECEIVED => translate('mail_title_order_received'),
            EmailTemplateKey::ADD_FUND_TO_WALLET => translate('mail_title_add_fund_to_wallet'),
            EmailTemplateKey::RESET_PASSWORD_VERIFICATION => translate('mail_title_reset_password_verification'),
        };
    }

    public function getBodyData(string $userType, $templateName): string
    {
        $words = match ($templateName) {
            EmailTemplateKey::REGISTRATION => translate('mail_text_registration'),
            EmailTemplateKey::REGISTRATION_VERIFICATION => translate('mail_text_registration_verification'),
            EmailTemplateKey::REGISTRATION_FROM_POS => translate('mail_text_registration_from_pos'),
            EmailTemplateKey::REGISTRATION_APPROVED => translate('mail_text_registration_approved'),
            EmailTemplateKey::REGISTRATION_DENIED => translate('mail_text_registration_denied'),
            EmailTemplateKey::ACCOUNT_ACTIVATION => translate('mail_text_account_activation'),
            EmailTemplateKey::ACCOUNT_SUSPENDED => translate('mail_text_account_suspended'),
            EmailTemplateKey::ACCOUNT_UNBLOCK => translate('mail_text_account_unblock'),
            EmailTemplateKey::ACCOUNT_BLOCK => translate('mail_text_account_block'),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => translate('mail_text_digital_product_download'),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => translate('mail_text_digital_product_otp'),
            EmailTemplateKey::ORDER_PLACE => translate('mail_text_order_place'),
            EmailTemplateKey::FORGET_PASSWORD => translate('mail_text_forgot_password'),
            EmailTemplateKey::ORDER_RECEIVED => translate('mail_text_order_received'),
            EmailTemplateKey::ADD_FUND_TO_WALLET => translate('mail_text_add_fund_to_wallet'),
            EmailTemplateKey::RESET_PASSWORD_VERIFICATION => translate('mail_text_reset_password_verification'),
            default => '',
        };

        if ($templateName === EmailTemplateKey::ADD_FUND_TO_WALLET) {
            return '<div style="text-align: center; ">' . $words . '</div><div style="text-align: center; "><br></div>';
        }

        if ($templateName === EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD) {
            return '<p>' . strtr($words, ['{emailId}' => '<b>{emailId}</b>']) . '<br></p>';
        }

        $recipient = match ($userType) {
            'admin' => '{adminName}',
            'customer' => '{userName}',
            'vendor' => '{vendorName}',
            'delivery-man' => '{deliveryManName}',
        };
        $body = '<p><b>' . strtr(translate('mail_text_hello'), ['{name}' => $recipient]) . '</b></p><p>' . $words . '</p>';

        return in_array($templateName, self::SAYS_WHERE_THE_SHOP_IS, true)
            ? $body . '<div>' . translate('mail_text_visit_the_shop') . '</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>'
            : $body;
    }

    /** @return array<string, mixed> all that a row of this letter is filled with, in the language in force */
    public function getNewRow(string $userType, string $templateName): array
    {
        return $this->getAddData(
            userType: $userType,
            templateName: $templateName,
            hideField: $this->getHiddenField(userType: $userType, templateName: $templateName),
            title: $this->getTitleData(userType: $userType, templateName: $templateName),
            body: $this->getBodyData(userType: $userType, templateName: $templateName),
        );
    }

    /** Whether a stored body is one the platform came with, which nobody has written over. */
    public function isAsShipped(string $userType, string $templateName, ?string $body): bool
    {
        return $this->fieldsAsShipped(words: ['body' => (string) $body], userType: $userType, templateName: $templateName) === ['body'];
    }

    /**
     * The fields of a stored letter that still say what its row was filled with. The body decides: once somebody has written it, the letter is theirs as a whole. Beside a shipped body a title,
     * a foot or a copyright line that somebody has changed by so much as one word is not among them.
     *
     * @return list<string>
     */
    public function fieldsNobodyWroteOver(EmailTemplate $template): array
    {
        $userType = (string) $template->getRawOriginal('user_type');
        $templateName = (string) $template->getRawOriginal('template_name');

        if (!in_array($templateName, $this->getEmailTemplateData(userType: $userType), true)) {
            return [];
        }

        $words = [];
        $writtenOut = $this->writtenOutWhenTheRowsWereFilled(template: $template);
        foreach (array_keys(self::SHIPPED_BEFORE) as $field) {
            $words[$field] = strtr((string) $template->getRawOriginal($field), $writtenOut);
        }
        $unchanged = $this->fieldsAsShipped(words: $words, userType: $userType, templateName: $templateName);

        return in_array('body', $unchanged, true) ? $unchanged : [];
    }

    /**
     * @param array<string, string> $words by the name of their field
     * @return list<string> the names of those that say what a row is filled with now or was filled with before
     */
    private function fieldsAsShipped(array $words, string $userType, string $templateName): array
    {
        $ofToday = app(MessageLanguage::class)->write(language: 'en', callback: fn (): array => $this->getNewRow(userType: $userType, templateName: $templateName));

        return array_values(array_filter(
            array_keys($words),
            static fn (string $field): bool => $words[$field] === $ofToday[$field] || in_array(substr(sha1($words[$field]), 0, 12), self::SHIPPED_BEFORE[$field], true),
        ));
    }

    /**
     * The name and the address of the shop and the year, as they stand written out in the rows of an older script, each beside its placeholder. What the shop was called then, where it stood and
     * which year it was is read off the rows nobody has saved since they were filled. A row that was saved may hold the owner's word instead: there a name or an address counts only when several
     * letters say it in the very places the script wrote it to, and a year only when a row of this letter was made in it.
     *
     * @return array<string, string>
     */
    private function writtenOutWhenTheRowsWereFilled(EmailTemplate $template): array
    {
        $platformsName = StorefrontResolver::fromConfig()->contextOfTheMarketItStartedIn()->serve(callback: static fn (): string => (string) getWebConfig(name: 'company_name'));
        $writtenOut = [$platformsName => '{companyName}', url('/') => '{websiteUrl}'];
        $platformsRows = EmailTemplate::query()
            ->where(app(MarketEmailTemplate::class)->thePlatformsOwnRow())
            ->toBase()
            ->get(['user_type', 'template_name', 'body', 'copyright_text', 'created_at', 'updated_at']);

        $saidInSavedRows = [];
        foreach ($platformsRows as $row) {
            $said = $this->saidByTheScriptIn(row: $row);
            if ($row->created_at === $row->updated_at) {
                $writtenOut = $said + $writtenOut;
            } elseif (in_array(substr(sha1(strtr((string) $row->body, $said)), 0, 12), self::SHIPPED_BEFORE['body'], true)) {
                $saidInSavedRows[] = array_filter(
                    $said,
                    static fn (string $placeholder, int|string $words): bool => $placeholder !== '{currentYear}' && str_contains((string) $row->body, (string) $words),
                    ARRAY_FILTER_USE_BOTH,
                );
            }
            if ($row->user_type === $template->getRawOriginal('user_type') && $row->template_name === $template->getRawOriginal('template_name')) {
                $writtenOut[substr((string) $row->created_at, 0, 4)] = '{currentYear}';
            }
        }
        $timesSaid = array_count_values(array_merge(...array_map(array_keys(...), $saidInSavedRows)));
        foreach ($saidInSavedRows as $said) {
            $writtenOut += array_filter($said, static fn (int|string $words): bool => $timesSaid[$words] > 1, ARRAY_FILTER_USE_KEY);
        }
        if ($template->created_at !== null) {
            $writtenOut[$template->created_at->format('Y')] = '{currentYear}';
        }
        unset($writtenOut['']);

        return $writtenOut;
    }

    /** @return array<string, string> what stands in the places of the year, the name and the address in one row, each beside its placeholder */
    private function saidByTheScriptIn(object $row): array
    {
        $said = [];
        if (preg_match('/ (\d{4}) (.+)\. [^.]+\.$/u', (string) $row->copyright_text, $line) === 1) {
            $said = [$line[1] => '{currentYear}', $line[2] => '{companyName}'];
        }
        if (preg_match('#<a href="(https?://[^"]+)" target="_blank">\1</a>#', (string) $row->body, $link) === 1) {
            $said[$link[1]] = '{websiteUrl}';
        }

        return $said;
    }
}
