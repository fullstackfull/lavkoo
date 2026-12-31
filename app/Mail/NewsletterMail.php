<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStoppedFromTheMailbox;
use App\Services\Marketing\MarketingStorefront;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * One issue of a shop's newsletter, for one person (I1-05).
 *
 * It is built while the shop it speaks for is in force, and that shop is the only one it names: in the subject, over the text, in the link to
 * the shop and in the link that stops the next issue.
 */
class NewsletterMail extends Mailable
{
    use CanBeStoppedFromTheMailbox, Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public string $text,
        public string $unsubscribeUrl,
        /** The country of the shop this issue speaks for, or null while there is one shop. */
        public ?string $storefront = null,
        /** The page its button leads to, or null for the front page of the shop. */
        public ?string $link = null,
    ) {
    }

    public function build(): self
    {
        $shopName = $this->storefront === null ? null : MarketingStorefront::nameOf(country: $this->storefront);

        return $this->subject(implode(' - ', array_filter([$this->title, $shopName])))
            ->view('email-templates.newsletter', [
                'companyName' => $shopName ?? getWebConfig(name: 'company_name'),
                'paragraphs' => preg_split('/\R{2,}/u', trim($this->text)) ?: [],
                'shopUrl' => $this->link ?? $this->shopUrl(),
                'unsubscribeUrl' => $this->unsubscribeUrl,
            ]);
    }

    /** The front page of this shop: told which shop to serve, and at the shop's own address where the website serves one, which its other pages keep. */
    private function shopUrl(): string
    {
        $home = route('home', array_filter(['storefront' => $this->storefront]));

        return app(StorefrontPathPrefix::class)->isEnabled() ? app(StorefrontUrl::class)->of(url: $home, country: $this->storefront) : $home;
    }
}
