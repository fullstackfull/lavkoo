<?php

namespace App\Services\Marketplace;

use App\Models\Seller;
use App\Models\SellerDevice;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;

/**
 * Who holds which phone or browser of a shop: registering one, and letting go of it.
 *
 * One device is one row, found by the hash of its push token whichever shop it was last registered at, so a phone that signs in as somebody else
 * changes hands instead of ringing for both. Which of them may be told of a thing is not decided here but at the moment of sending, by
 * {@see \App\Services\Notification\SellerPhones}.
 *
 * Off is how the platform ships, and off is answered before anything is asked of the database: every method here returns at once, the one column
 * of the shop's row is all there is, and only the owner writes it. The same holds before the table exists.
 */
final class SellerDevices
{
    private const SWITCH = 'gcc.seller.staff_phones';

    /** Where the vendor panel remembers which browser this session registered, so that signing out lets go of that one and of no other. */
    private const BROWSER_OF_THIS_SESSION = 'seller_push_browser';

    /** Firebase's word for a push token whose app is gone. Its other refusals are about the message or the account, and end no device. */
    private const DEAD = 'UNREGISTERED';

    public function isOn(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN) && Schema::hasTable((new SellerDevice())->getTable());
    }

    /** The phone in this person's hand is theirs from now on, whoever held it before. */
    public function register(SellerPrincipal $person, string $pushToken, mixed $platform, ?string $language): void
    {
        if (!$this->isOn()) {
            return;
        }

        $this->hand(to: $person, pushToken: $pushToken, platform: in_array($platform, SellerDevice::PHONES, true) ? $platform : null, language: $language);
    }

    /** The phone in the hand of the shop's owner, for the one API that signs in nobody else. */
    public function registerTheOwner(Seller $seller, string $pushToken, ?string $language): void
    {
        $this->register(person: SellerPrincipal::owner($seller), pushToken: $pushToken, platform: null, language: $language);
    }

    /** The same for a browser signed in to the vendor panel. */
    public function registerThisBrowser(SellerPrincipal $person, string $pushToken, ?string $language): void
    {
        if (!$this->isOn()) {
            return;
        }

        $this->hand(to: $person, pushToken: $pushToken, platform: SellerDevice::WEB, language: $language);
        session()->put(self::BROWSER_OF_THIS_SESSION, SellerDevice::hashOf($pushToken));
    }

    /** A staff member reads another language from now on. An owner's language is kept on the shop's row, where it has always been. */
    public function speakTo(SellerPrincipal $person, mixed $language): void
    {
        if ($person->staffId() === null || !$this->isOn()) {
            return;
        }

        // An app may name a language by a code the store does not file its texts under; the one its request was answered in is then the nearest.
        $written = in_array($language, LocalisedSettings::activeLocales(), true) ? $language : App::getLocale();

        SellerDevice::query()->heldBy(sellerId: $person->sellerId(), staffId: $person->staffId())->ofTheApp()->update(['language' => $written]);
    }

    /** Signing out of the seller app ends the app's phones of that person. Their browser has a session of its own and stays. */
    public function letGoOfThePhones(int $sellerId, ?int $staffId): void
    {
        if ($this->isOn()) {
            $this->end(SellerDevice::query()->heldBy(sellerId: $sellerId, staffId: $staffId)->ofTheApp());
        }
    }

    /** Signing out of the vendor panel ends the one browser that signed out. */
    public function letGoOfThisBrowser(int $sellerId, ?int $staffId): void
    {
        $browser = $this->isOn() ? session()->pull(self::BROWSER_OF_THIS_SESSION) : null;

        if (is_string($browser)) {
            $this->end(SellerDevice::query()->heldBy(sellerId: $sellerId, staffId: $staffId)->where('push_token_hash', $browser));
        }
    }

    /** Everything this person was alerted on: their password changed, or they were switched off or removed. */
    public function letGoOfThePerson(int $sellerId, ?int $staffId): void
    {
        if (!$this->isOn()) {
            return;
        }

        if ($staffId === null) {
            $this->fileWhatTheShopsRowNames($sellerId);
        }

        $this->end(SellerDevice::query()->heldBy(sellerId: $sellerId, staffId: $staffId));
    }

    /** A shop that has closed alerts nobody, and keeps nobody's phone. */
    public function letGoOfTheShop(int $sellerId): void
    {
        if ($this->isOn()) {
            $this->end(SellerDevice::query()->where('seller_id', $sellerId)->whereNull('ended_at'));
            SellerDevice::query()->where('seller_id', $sellerId)->whereNotNull('ended_at')->delete();
        }
    }

    /** Firebase says the app behind this push token is gone, so the device is let go of; any other answer changes nothing. */
    public function letGoIfDead(string $pushToken, mixed $answer): void
    {
        if (!$answer instanceof Response || !$this->saysTheTokenIsDead($answer) || !$this->isOn()) {
            return;
        }

        $holder = $this->shopWhoseColumnNames($pushToken);

        // A phone only the shop's column knows has no row to end, and the column is never emptied: the row that says so is written now.
        if ($holder !== null) {
            SellerDevice::query()->firstOrCreate(['push_token_hash' => SellerDevice::hashOf($pushToken)], ['seller_id' => $holder]);
        }

        $this->end(SellerDevice::query()->where('push_token_hash', SellerDevice::hashOf($pushToken)));
    }

    private function hand(SellerPrincipal $to, string $pushToken, ?string $platform, ?string $language): void
    {
        SellerDevice::query()->updateOrCreate(['push_token_hash' => SellerDevice::hashOf($pushToken)], [
            'seller_id' => $to->sellerId(),
            'staff_id' => $to->staffId(),
            'platform' => $platform,
            'language' => $language,
            'push_token' => $pushToken,
            'last_seen_at' => now(),
            'ended_at' => null,
        ]);
    }

    /**
     * Forgets devices. One that a shop's column still names keeps its row, filed under that shop and without its token, its holder or their
     * language: the column is never emptied, so the row is what says that nobody holds that phone any more. So does one whose token can no longer
     * be read, because nobody can say which column names it.
     */
    private function end(Builder $devices): void
    {
        foreach ($devices->get() as $device) {
            $token = $device->pushToken();
            $namedBy = $token === null ? $device->seller_id : $this->shopWhoseColumnNames($token);

            $namedBy === null
                ? $device->delete()
                : $device->update(['seller_id' => $namedBy, 'staff_id' => null, 'language' => null, 'push_token' => null, 'ended_at' => now()]);
        }
    }

    /** The owner's phone may be known to the shop's row alone. Letting go of it takes a row that can say so, and one that somebody else holds stays theirs. */
    private function fileWhatTheShopsRowNames(int $sellerId): void
    {
        $seller = Seller::query()->find($sellerId);

        foreach (array_filter([$seller?->cm_firebase_token, $seller?->cm_firebase_token_web]) as $pushToken) {
            SellerDevice::query()->firstOrCreate(['push_token_hash' => SellerDevice::hashOf($pushToken)], ['seller_id' => $sellerId]);
        }
    }

    private function shopWhoseColumnNames(string $pushToken): ?int
    {
        $sellerId = Seller::query()->where('cm_firebase_token', $pushToken)->orWhere('cm_firebase_token_web', $pushToken)->value('id');

        return $sellerId === null ? null : (int) $sellerId;
    }

    private function saysTheTokenIsDead(Response $answer): bool
    {
        return in_array(self::DEAD, array_column((array) $answer->json('error.details'), 'errorCode'), true);
    }
}
