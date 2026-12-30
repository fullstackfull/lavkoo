<?php

namespace App\Services\Notification;

use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontPushTopics;
use App\Services\Storefront\StorefrontUrl;
use App\Services\Theme\PictureOfTheShop;

/**
 * What only a browser reads of a push: the page a tap opens and the picture beside the words. Without a page, what the browser loads to show a notice puts it
 * away at the tap and opens nothing.
 *
 * The app on a phone passes this part over and opens what the data names, as it always has. A browser takes notices from an https site only, and the push service
 * refuses the WHOLE message, for the phones as well, when the page is not an https one: any other address adds nothing.
 */
final readonly class PartForBrowsers
{
    public function __construct(
        private PictureOfTheShop $picture,
        private StorefrontPathPrefix $paths,
        private StorefrontUrl $urls,
    ) {
    }

    /**
     * What to add to a message that is about this page.
     *
     * @return array{webpush?: array{fcm_options: array{link: string}, notification?: array{icon: string}}}
     */
    public function opening(?string $page): array
    {
        if (filter_var($page, FILTER_VALIDATE_URL) === false || parse_url($page, PHP_URL_SCHEME) !== 'https') {
            return [];
        }

        $icon = $this->icon();

        return ['webpush' => ['fcm_options' => ['link' => $page]] + ($icon === '' ? [] : ['notification' => ['icon' => $icon]])];
    }

    /**
     * What to add to a message that names no page: a tap opens the front of the shop it speaks for.
     *
     * @param string $audience the topic it is published to, or the condition that begins with that topic
     * @return array{webpush?: array{fcm_options: array{link: string}, notification?: array{icon: string}}}
     */
    public function openingTheShopOf(string $audience): array
    {
        $home = url('/');
        $market = preg_match('/\w+/', $audience, $topic) === 1 ? StorefrontPushTopics::marketOfCustomerMarketing(topic: $topic[0]) : null;

        return $this->opening(page: $market !== null && $this->paths->isEnabled() ? $this->urls->of(url: $home, country: $market) : $home);
    }

    /** Beside the words of every notice, also of one the browser writes itself. */
    public function icon(): string
    {
        return $this->picture->drawnAs(file: 'app-icon.png', orUploadedAs: 'company_fav_icon');
    }
}
