<?php

namespace App\Services\Storefront;

use App\Http\Middleware\EncryptCookies;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeManager;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * What a page needs that is shown when something else failed: a refusal, a shop that is stopped, a letter's last page. It asks the shop for its language and its look, and has an answer
 * of its own when nothing answers there, because what failed may be the very database that knows them.
 */
final class LonePage
{
    /** A refused reader is told how long to wait, up to an hour; a longer wait is not counted down in front of anyone. */
    private const LONGEST_COUNT = 3600;

    /** Settles the language before the first word is asked for. Without a shop to ask it is the reader's own, for this one page. */
    public static function speak(): void
    {
        rescue(self::recogniseTheReader(...), report: false);
        if (rescue(static fn (): bool => translate('home') !== null, false, report: false)) {
            return;
        }

        $language = LanguageOfAFolder::withoutAShopToAsk(asked: request()->getPreferredLanguage());
        session()->now('local', $language);
        session()->now('direction', LanguageOfAFolder::isWrittenFromRightToLeft($language) ? 'rtl' : 'ltr');
    }

    /**
     * An address where nothing lives passes none of the doors behind which a reader is known, so their session is opened here, to be read and never written back.
     * Without it whoever reads the shop in Arabic is told in the shop's first language that there is no such page.
     */
    private static function recogniseTheReader(): void
    {
        $session = session()->driver();
        $name = $session->getName();
        $kept = request()->cookies->get($name);
        if ($session->isStarted() || !is_string($kept)) {
            return;
        }

        $id = CookieValuePrefix::validate($name, Crypt::decrypt($kept, EncryptCookies::serialized($name)), Crypt::getAllKeys());
        if ($id !== null) {
            $session->setId($id);
            $session->start();
        }
    }

    /** In the words of whoever refused; the two sentences the framework has of its own are English in every language, so they are said here. */
    public static function whyItIsRefused(Throwable $refusal): string
    {
        return match (true) {
            $refusal instanceof InvalidSignatureException => translate('this_link_is_incomplete_or_no_longer_works'),
            in_array($refusal->getMessage(), ['', 'This action is unauthorized.'], true) => translate('it_belongs_to_somebody_else_or_asks_for_a_right_you_do_not_have'),
            default => __($refusal->getMessage()),
        };
    }

    /** @return array<string, mixed> */
    public static function look(): array
    {
        $settings = rescue(static fn (): ?array => app(StorefrontThemeRenderer::class)->publishedGlobalSettings(app(ThemeManager::class)), report: false);

        return $settings['experience'] ?? ExperienceContract::defaults();
    }

    /** Which panel the address belongs to: its people are sent back into it and not into the shop. */
    public static function panel(): ?string
    {
        return match (true) {
            request()->is('admin', 'admin/*') => 'admin',
            request()->is('vendor', 'vendor/*') && !request()->is('vendor/auth/registration*') => 'vendor',
            default => null,
        };
    }

    public static function home(): string
    {
        $panel = self::panel();
        $name = $panel === null ? 'home' : "{$panel}.dashboard.index";

        return Route::has($name) ? route($name) : url('/');
    }

    /** The page the reader came from, when it is one of ours and not the one that refused them. */
    public static function before(): ?string
    {
        $before = (string) request()->headers->get('referer');
        $isOurs = str_starts_with($before, rtrim(url('/'), '/') . '/');

        return $isOurs && $before !== request()->fullUrl() ? $before : null;
    }

    public static function secondsToWait(?Throwable $exception): ?int
    {
        $headers = $exception instanceof HttpExceptionInterface ? array_change_key_case($exception->getHeaders()) : [];
        $seconds = (int) ($headers['retry-after'] ?? 0);

        return $seconds > 0 && $seconds <= self::LONGEST_COUNT ? $seconds : null;
    }
}
