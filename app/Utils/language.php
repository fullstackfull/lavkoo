<?php

use App\Services\Commerce\RuleWords;
use App\Services\Localization\DateInWords;
use App\Services\Localization\NamesAnInstallationGives;
use App\Services\Localization\NamesOfTheMonths;
use App\Services\Localization\NumberInWords;
use App\Utils\RequestArea;
use Carbon\CarbonInterval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use App\Utils\AtomicFile;

if (!function_exists('translate')) {
    function translate($key = null): string|null
    {
        $local = getDefaultLanguage();
        if ($key) {
            App::setLocale($local);
            $key = getOrPutTranslateMessageValueByKey(local: $local, key: $key);
        }
        if (!isApiRequest()) {
            App::setLocale(getLanguageCode(country_code: $local));
        }
        return $key;
    }

    function getOrPutTranslateMessageValueByKey(string $local, string $key): array|string|null
    {
        try {
            $translatedMessagesArray = messagesOfLanguageFile(path: base_path('resources/lang/' . $local . '/messages.php'));
            $newMessagesArray = messagesOfLanguageFile(path: base_path('resources/lang/' . $local . '/new-messages.php'));
            $key = str_replace('"', '', $key);
            $key = str_replace(' ', '_', $key);
            $processedKey = ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)));

            $isKnown = array_key_exists($key, $translatedMessagesArray) || array_key_exists($key, $newMessagesArray);

            if (!$isKnown && !isTranslationKeyWithMarkup(key: $key)) {
                $targetPath = base_path('resources/lang/' . $local . '/new-messages.php');
                addNewTranslationMessage(path: $targetPath, key: $key, message: $processedKey);

                // Two caches still hold the PRE-write copy of the file we just rewrote, and both
                // answer the next translate() call in this same request with stale data:
                //   - OPcache keeps the compiled include. The next include() of this path can hand
                //     back the array as it was before this write, so the key added here is lost on
                //     the following write.
                //   - Laravel's translator loads a language group once per request. The next call
                //     for this key takes the array_key_exists() branch below and resolves through
                //     __('new-messages.<key>') against the copy read before the write, printing the
                //     raw key — "New-messages.free_delivery" instead of "Free delivery".
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($targetPath, true);
                }
                $translator = app('translator');
                $translator->load('*', 'new-messages', $local);
                $translator->addLines(['new-messages.' . $key => $processedKey], $local);

                $message = $processedKey;
            } elseif (!$isKnown) {
                $message = $processedKey;
            } elseif (array_key_exists($key, $translatedMessagesArray)) {
                $message = __('messages.' . $key);
            } elseif (array_key_exists($key, $newMessagesArray)) {
                $message = __('new-messages.' . $key);
            } else {
                $message = __('messages.' . $key);
            }
        } catch (Throwable $exception) {
            // A corrupt or unreadable language file is a ParseError, which is an Error and not an
            // Exception: it used to escape this handler and fatal the request. Falling back to the
            // humanised key keeps the page up while the file is repaired.
            report($exception);
            $message = ucfirst(str_replace('_', ' ', removeSpecialCharacters(str_replace("\'", "'", $key))));
        }
        // A name that begins small on purpose (iPhone, cURL) stays as it is written, and so does the word that only ever stands between two figures.
        return $local == 'en' && !preg_match('/^(?:[a-z][A-Z]|of$)/', (string) $message) ? ucfirst($message) : $message;
    }
}

if (!function_exists('messagesOfLanguageFile')) {
    /**
     * A page asks for hundreds of words and the two files are a megabyte and a half, which PHP reads anew for each word when OPcache does not hold
     * them: on the command line, and for as long as a file is younger than the request. They are read once, and again when the file is another one.
     */
    function messagesOfLanguageFile(string $path): array
    {
        static $read = [];
        clearstatcache();
        $version = is_file($path) ? [fileinode($path), filesize($path), filemtime($path)] : null;

        if ($version === null || ($read[$path]['version'] ?? null) !== $version) {
            $read[$path] = ['version' => $version, 'messages' => include($path)];
        }

        return $read[$path]['messages'];
    }
}

if (!function_exists('translateIfKnown')) {
    /**
     * What a record holds and somebody may have typed: the title of a notification, the reference of a wallet movement. It is translated when it
     * is a word of the platform and shown as it is otherwise. translate() would write it into the language file, where every order number and
     * every title became a row of the admin's translation screen.
     */
    function translateIfKnown(?string $text): string
    {
        $folder = base_path('resources/lang/' . getDefaultLanguage());
        $key = str_replace(['"', ' '], ['', '_'], (string) $text);
        $isKnown = array_key_exists($key, messagesOfLanguageFile(path: "$folder/messages.php")) || array_key_exists($key, messagesOfLanguageFile(path: "$folder/new-messages.php"));

        return $isKnown ? (string) translate($key) : (string) $text;
    }
}

if (!function_exists('nameForItsReaders')) {
    /** A name out of a row of the shop, for whoever reads the page: one an installation gave in English is said in their language, and one somebody wrote stays as it is. */
    function nameForItsReaders(?string $name): string
    {
        $said = getDefaultLanguage() === 'en' ? null : NamesAnInstallationGives::inTheLanguageOfThePage(name: (string) $name);

        return $said ?? (string) $name;
    }
}

if (!function_exists('addNewTranslationMessage')) {
    /**
     * Adds a message to a language file. Every request that renders a page with a key the file does not know does it at the same moment, so the
     * file is read again once the lock is held (a key that another request added meanwhile stays, with its text) and replaced in one step.
     * Where the file system has no locks the key is added without one, as it was before the lock: a key that a concurrent add loses is added again
     * by the next request that renders it, and there is no screen that could tell anyone the page could not store it.
     */
    function addNewTranslationMessage(string $path, string $key, string $message): void
    {
        AtomicFile::rewrite(path: $path, change: function () use ($path, $key, $message): string {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($path, true);
            }
            $messages = include $path;
            $messages[$key] ??= $message;

            return getLanguageFileContents(messages: $messages);
        }, lockIsRequired: false);
    }
}

if (!function_exists('getLanguageFileContents')) {
    /**
     * The text of a language file. var_export, not string concatenation: a translation carrying a quote, a backslash or a $ used to be written
     * into a double-quoted PHP string as-is, which made the file unparsable (or ran it) — and this file is included on EVERY translate() call,
     * so one such value took the whole site down with a fatal on every request.
     */
    function getLanguageFileContents(array $messages): string
    {
        $contents = "<?php\n\nreturn [\n";
        foreach ($messages as $key => $value) {
            $contents .= "\t" . var_export((string) $key, true) . ' => ' . var_export((string) $value, true) . ",\n";
        }

        return $contents . "];\n";
    }
}

if (!function_exists('isTranslationKeyWithMarkup')) {
    /**
     * A page may hand translate() a value a visitor chose (`translate(request('type'))`), and a key that was not known is written into the
     * language file, which the admin's translation screen lists. A key that holds a tag or a control character is never stored: its text is
     * shown with the characters removed, and nothing a visitor typed becomes a row of the admin's screen.
     */
    function isTranslationKeyWithMarkup(string $key): bool
    {
        return preg_match('/[<>\x00-\x1F\x7F]/', $key) === 1;
    }
}

if (!function_exists('getDirectoriesByGivenPath')) {
    function getDirectoriesByGivenPath(string $path): array
    {
        $directories = [];
        $items = scandir($path);
        foreach ($items as $item) {
            if ($item == '..' || $item == '.')
                continue;
            if (is_dir($path . '/' . $item))
                $directories[] = $item;
        }
        return $directories;
    }
}


if (!function_exists('removeSpecialCharacters')) {
    function removeSpecialCharacters(string|null $text): string|null
    {
        return str_ireplace(['\'', '"', ';', '<', '>', '?', '“', '”'], ' ', preg_replace('/\s\s+/', ' ', $text));
    }
}

if (!function_exists('isApiRequest')) {
    /** The API names its language in a header, which its middleware turns into the locale of the whole request. */
    function isApiRequest(): bool
    {
        return request()->segment(1) === 'api';
    }
}

if (!function_exists('addressTypeName')) {
    /** What an address calls itself. The word for somebody's home is not, in every language, the word for a store's first page, nor is "other" the word for other people. */
    function addressTypeName(?string $type): string
    {
        return (string) match (strtolower((string) $type)) {
            'home' => translate('address_type_home'),
            'others' => translate('address_type_others'),
            default => translate($type),
        };
    }
}

if (!function_exists('getDefaultLanguage')) {
    function getDefaultLanguage(): string
    {
        if (RequestArea::isApi()) {
            $lang = App::getLocale();
        } elseif (session()->has('local')) {
            $lang = session('local');
        } else {
            $code = 'en';
            $direction = 'ltr';
            foreach (webConfigList(name: 'language') as $ln) {
                if (array_key_exists('default', $ln) && $ln['default']) {
                    $code = $ln['code'];
                    if (array_key_exists('direction', $ln)) {
                        $direction = $ln['direction'];
                    }
                }
            }
            session()->put('local', $code);
            Session::put('direction', $direction);
            $lang = $code;
        }
        return $lang;
    }
}

if (!function_exists('readTheWebsiteIn')) {
    /**
     * The language of this visit from here on. The direction goes with it: once the session holds a language, nobody asks for its direction again.
     *
     * @param array<string, mixed> $language an entry of the shop's list of languages
     */
    function readTheWebsiteIn(array $language): void
    {
        session()->put('local', $language['code']);
        session()->put('direction', $language['direction'] ?? 'ltr');
    }
}

if (!function_exists('getLanguageName')) {
    function getLanguageName(string $key): string
    {
        foreach (webConfigList(name: 'language') as $value) {
            if ($value['code'] == $key) {
                $key = $value['name'];
            }
        }
        return $key;
    }
}

if (!function_exists('getLanguageCode')) {
    function getLanguageCodeList(): array
    {
        return [
            'af-ZA',
            'am-ET',
            'ar-AE',
            'ar-BH',
            'ar-DZ',
            'ar-EG',
            'ar-IQ',
            'ar-JO',
            'ar-KW',
            'ar-LB',
            'ar-LY',
            'ar-MA',
            'ar-OM',
            'ar-QA',
            'ar-SA',
            'ar-SY',
            'ar-TN',
            'ar-YE',
            'az-Cyrl-AZ',
            'az-Latn-AZ',
            'be-BY',
            'bg-BG',
            'bn-BD',
            'bs-Cyrl-BA',
            'bs-Latn-BA',
            'ca-AD',
            'cs-CZ',
            'da-DK',
            'de-AT',
            'de-CH',
            'de-DE',
            'de-LI',
            'de-LU',
            'dv-MV',
            'el-GR',
            'en-AU',
            'en-BZ',
            'en-CA',
            'en-GB',
            'en-IE',
            'en-JM',
            'en-MY',
            'en-NZ',
            'en-SG',
            'en-TT',
            'en-US',
            'en-ZA',
            'en-ZW',
            'es-AR',
            'es-BO',
            'es-CL',
            'es-CO',
            'es-CR',
            'es-DO',
            'es-EC',
            'es-ES',
            'es-GT',
            'es-HN',
            'es-MX',
            'es-NI',
            'es-PA',
            'es-PE',
            'es-PR',
            'es-PY',
            'es-SV',
            'es-US',
            'es-UY',
            'es-VE',
            'et-EE',
            'fa-IR',
            'fi-FI',
            'fil-PH',
            'fo-FO',
            'fr-BE',
            'fr-CA',
            'fr-CH',
            'fr-FR',
            'fr-LU',
            'fr-MC',
            'he-IL',
            'hi-IN',
            'hr-BA',
            'hr-HR',
            'hu-HU',
            'hy-AM',
            'id-ID',
            'ig-NG',
            'is-IS',
            'it-CH',
            'it-IT',
            'ja-JP',
            'ka-GE',
            'kk-KZ',
            'kl-GL',
            'km-KH',
            'ko-KR',
            'ky-KG',
            'lb-LU',
            'lo-LA',
            'lt-LT',
            'lv-LV',
            'mi-NZ',
            'mk-MK',
            'mn-MN',
            'ms-BN',
            'ms-MY',
            'mt-MT',
            'nb-NO',
            'ne-NP',
            'nl-BE',
            'nl-NL',
            'pl-PL',
            'prs-AF',
            'ps-AF',
            'pt-BR',
            'pt-PT',
            'ro-RO',
            'ru-RU',
            'rw-RW',
            'sv-SE',
            'si-LK',
            'sk-SK',
            'sl-SI',
            'sq-AL',
            'sr-Cyrl-BA',
            'sr-Cyrl-CS',
            'sr-Cyrl-ME',
            'sr-Cyrl-RS',
            'sr-Latn-BA',
            'sr-Latn-CS',
            'sr-Latn-ME',
            'sr-Latn-RS',
            'sw-KE',
            'tg-Cyrl-TJ',
            'th-TH',
            'tk-TM',
            'tr-TR',
            'uk-UA',
            'ur-PK',
            'uz-Cyrl-UZ',
            'uz-Latn-UZ',
            'vi-VN',
            'wo-SN',
            'yo-NG',
            'zh-CN',
            'zh-HK',
            'zh-MO',
            'zh-SG',
            'zh-TW',

            // Newly added missing locales
            'en-AG',
            'en-AI',
            'pt-AO',
            'en-AS',
            'nl-AW',
            'sv-AX',
            'en-BB',
            'fr-BF',
            'rn-BI',
            'fr-BJ',
            'en-BM',
            'dz-BT',
            'en-BW',
            'en-CC',
            'fr-CD',
            'fr-CF',
            'fr-CG',
            'fr-CI',
            'en-CK',
            'fr-CM',
            'es-CU',
            'pt-CV',
            'en-CX',
            'el-CY',
            'fr-DJ',
            'en-DM',
            'ar-EH',
            'ti-ER',
            'en-FJ',
            'en-FK',
            'en-FM',
            'fr-GA',
            'en-GD',
            'fr-GF',
            'en-GH',
            'en-GI',
            'en-GM',
            'fr-GN',
            'fr-GP',
            'es-GQ',
            'en-GU',
            'pt-GW',
            'en-GY',
            'en-HM',
            'ht-HT',
            'en-IO',
            'en-KI',
            'ar-KM',
            'en-KN',
            'ko-KP',
            'en-KY',
            'en-LC',
            'en-LR',
            'en-LS',
            'ro-MD',
            'fr-MG',
            'en-MH',
            'bm-ML',
            'my-MM',
            'en-MP',
            'fr-MQ',
            'ar-MR',
            'en-MS',
            'en-MU',
            'en-MW',
            'pt-MZ',
            'en-NA',
            'fr-NC',
            'fr-NE',
            'en-NF',
            'en-NR',
            'en-NU',
            'fr-PF',
            'en-PG',
            'fr-PM',
            'en-PN',
            'ar-PS',
            'en-PW',
            'en-SB',
            'fr-SC',
            'ar-SD',
            'en-SH',
            'no-SJ',
            'it-SM',
            'fr-SN',
            'so-SO',
            'nl-SR',
            'pt-ST',
            'en-SZ',
            'en-TC',
            'fr-TD',
            'fr-TF',
            'fr-TG',
            'en-TK',
            'pt-TL',
            'en-TO',
            'en-TV',
            'sw-TZ',
            'en-UG',
            'en-UM',
            'la-VA',
            'en-VC',
            'en-VG',
            'en-VI',
            'bi-VU',
            'fr-WF',
            'sm-WS',
            'fr-YT',
            'en-ZM',
            'en-ZW'
        ];
    }
}

if (!function_exists('getLanguageCode')) {
    function getLanguageCode(string $country_code): string
    {
        // The Arabic of Kuwait is kept under `ks`, which is the code of no country: without this its dates and refusals are written in English.
        if (strtolower($country_code) === 'ks') {
            return 'ar';
        }

        $scripts = [];
        if (Str::contains($country_code, '-')) {
            $countryCodeArr = explode('-', $country_code);
            $country_code = $countryCodeArr[0];
        }
        $locales = getLanguageCodeList();
        foreach ($locales as $locale) {
            $localeRegion = explode('-', $locale);
            if (strtoupper($country_code) === strtoupper(end($localeRegion))) {
                if (Str::contains($country_code, '-')) {
                    return $localeRegion[0] . '-' . end($scripts);
                }
                return $localeRegion[0];
            }
        }
        return "en";
    }
}

if (!function_exists('languageNameForItsReaders')) {
    /** The name a language has among those who read it. A name the shop chose itself is left as it is. */
    function languageNameForItsReaders(string $code, string $name): string
    {
        $locale = getLanguageCode(country_code: $code);
        if (!class_exists(Locale::class) || strcasecmp(trim($name), (string) Locale::getDisplayLanguage($locale, 'en')) !== 0) {
            return $name;
        }

        return Str::ucfirst(Locale::getDisplayLanguage($locale, $locale));
    }
}

if (!function_exists('dateForItsReaders')) {
    /** A date with its month, its half of the day and its comma in the writing of the language the page is read in. */
    function dateForItsReaders(mixed $date, string $format): string
    {
        if (empty($date)) {
            return '';
        }

        $locale = getLanguageCode(country_code: getDefaultLanguage());
        $written = DateInWords::of(date: Carbon::parse($date), locale: $locale, format: $format);

        return $locale === 'ar' ? str_replace(',', '،', $written) : $written;
    }
}

if (!function_exists('waitingTime')) {
    /** How long somebody still has to wait, as the reader says it: "دقيقتين 5 ثواني". The shop's Arabic is called `sa`, which is Sanskrit to the library that writes the times. */
    function waitingTime(int|float $seconds): string
    {
        return CarbonInterval::seconds($seconds)->cascade()->locale(getLanguageCode(country_code: getDefaultLanguage()))->forHumans();
    }
}

if (!function_exists('sideBySide')) {
    /**
     * Facts said one after the other in one line of text, parted by the comma of the script the page is read in. Where they stand in markup, the layout parts them.
     *
     * @param array<array-key, string|int|float|null> $facts an empty one is left out
     */
    function sideBySide(array $facts): string
    {
        return implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_filter($facts, static fn (string|int|float|null $fact): bool => trim((string) $fact) !== ''));
    }
}

if (!function_exists('beforeOneNamedInASentence')) {
    /** What parts the things a sentence names, "one, two and three", as it stands before the one at $place of $all. Arabic writes its "and" onto the word that follows. */
    function beforeOneNamedInASentence(int $place, int $all): string
    {
        return match (true) {
            $place === 0 => '',
            $place === $all - 1 => ' ' . RuleWords::andThen(),
            default => Session::get('direction') === 'rtl' ? '، ' : ', ',
        };
    }
}

if (!function_exists('asked')) {
    /** A question with exactly one mark at its end, in the script the page is read in, whether its text already has one, two or none. */
    function asked(?string $question): string
    {
        $mark = match (true) {
            Session::get('direction') === 'rtl' => '؟',
            Session::get('local') === 'fr' => "\u{00A0}?",
            default => '?',
        };

        return preg_replace('/[\s?؟.!:]+$/u', '', (string) $question) . $mark;
    }
}

if (!function_exists('isReadFromTheRight')) {
    /**
     * Whether the reader's language is written from the right. It asks for the language first, because a visit that has chosen none holds no
     * direction until somebody does; an app holds no session at all, so its direction is the one of the language it asks in.
     */
    function isReadFromTheRight(): bool
    {
        $language = getDefaultLanguage();
        if (RequestArea::isApi()) {
            return collect(webConfigList(name: 'language'))->pluck('direction', 'code')->get($language) === 'rtl';
        }

        return Session::get('direction') === 'rtl';
    }
}

if (!function_exists('directionOfWords')) {
    /**
     * Which way words are read that somebody wrote in a language of his own: an English question on an Arabic page keeps its mark at its end.
     * One Arabic letter is enough for "rtl", because a sentence that only begins with the name of a brand is still an Arabic one.
     */
    function directionOfWords(?string $words): string
    {
        return preg_match('/\p{Arabic}/u', (string) $words) === 1 ? 'rtl' : 'ltr';
    }
}

if (!function_exists('countedWord')) {
    /** The word beside a number in the form its language asks for: "أيام" beside 5, "يومًا" beside 14, "day" beside 1. */
    function countedWord(string $of, int|float $count): string
    {
        $forms = formsOfACountedWord(of: $of);

        return $forms[NumberInWords::placeOfItsForm(count: $count, forms: count($forms), language: getDefaultLanguage())];
    }
}

if (!function_exists('countOf')) {
    /** The number and its word: "5 أيام", "14 يومًا", "1 day". Arabic says one and two with the word alone and writes no figure: "يوم واحد", "يومين". */
    function countOf(string $of, int|float $count): string
    {
        $forms = formsOfACountedWord(of: $of);
        if (count($forms) === 3 && ($count == 1 || $count == 2)) {
            $isFeminine = str_ends_with($forms[0], 'ة');
            $dual = in_array($of, ['second', 'minute', 'hour', 'day', 'week', 'month', 'time'], true) ? 'ين' : 'ان';

            return $count == 1 ? $forms[0] . "\u{00A0}" . ($isFeminine ? 'واحدة' : 'واحد') : ($isFeminine ? mb_substr($forms[0], 0, -1) . 'ت' : $forms[0]) . $dual;
        }

        return NumberInWords::figure(number: $count, language: getDefaultLanguage()) . "\u{00A0}" . countedWord(of: $of, count: $count);
    }
}

if (!function_exists('formsOfACountedWord')) {
    /**
     * The forms a language gives the word of something that is counted. Arabic has three (one, three to ten, eleven to ninety-nine), English two,
     * Bengali and Hindi one; they stand in one text with bars between them.
     *
     * @return list<string>
     */
    function formsOfACountedWord(string $of): array
    {
        return explode('|', lcfirst(match ($of) {
            'second' => translate('counted_seconds'),
            'minute' => translate('counted_minutes'),
            'hour' => translate('counted_hours'),
            'day' => translate('counted_days'),
            'week' => translate('counted_weeks'),
            'month' => translate('counted_months'),
            'piece' => translate('counted_pieces'),
            'point' => translate('counted_points'),
            'order' => translate('counted_orders'),
            'product' => translate('counted_products'),
            'customer' => translate('counted_customers'),
            'person' => translate('counted_people'),
            'time' => translate('counted_times'),
            'file' => translate('counted_files'),
            'article' => translate('counted_articles'),
            'review' => translate('counted_reviews'),
            'section' => translate('counted_sections'),
            'change' => translate('counted_changes'),
            'message' => translate('counted_messages'),
            'seller' => translate('counted_sellers'),
            'settlement' => translate('counted_settlements'),
            'value' => translate('counted_values'),
            'text' => translate('counted_words'),
            'style' => translate('counted_styles'),
            'payment' => translate('counted_payments'),
        }));
    }
}

if (!function_exists('autoTranslatorBatchedMode')) {
    function autoTranslatorBatchedMode(string $text, string $sourceLang, string $targetLang): string
    {
        $apiTargetLang = ($targetLang === 'sr-Latn') ? 'sr' : $targetLang;

        $url = "https://translate.googleapis.com/translate_a/single?client=gtx&ie=UTF-8&oe=UTF-8&dt=t"
            . "&sl={$sourceLang}&tl={$apiTargetLang}&q=" . urlencode($text);

//        $cleanText = urlencode(str_replace('_', ' ', $text));
//        $url = "https://translate.googleapis.com/translate_a/single?client=gtx&ie=UTF-8&oe=UTF-8&dt=t&sl="
//            . $sourceLang . "&tl=" . $apiTargetLang . "&q=" . $cleanText;

        $response = @file_get_contents($url);
        if ($response === false) {
            return '';
        }

        $data = json_decode($response, true);
        if (!isset($data[0])) {
            return '';
        }

        $translated = '';
        foreach ($data[0] as $item) {
            $translated .= $item[0];
        }

        $translated = str_replace('\n', "\n", $translated);
        if (needsTransliteration($targetLang)) {
            $translated = transliterateCyrillicToLatin($translated, $targetLang);
        }
        return trim($translated);
    }
}

if (!function_exists('autoTranslator')) {
    function autoTranslator(string $text, string $sourceLang, string $targetLang): array|string
    {
        // Map sr-Latn to sr for translation
        $apiTargetLang = ($targetLang === 'sr-Latn') ? 'sr' : $targetLang;

        $cleanText = urlencode(str_replace('_', ' ', $text));
        $url = "https://translate.googleapis.com/translate_a/single?client=gtx&ie=UTF-8&oe=UTF-8&dt=t&sl="
            . $sourceLang . "&tl=" . $apiTargetLang . "&q=" . $cleanText;

        $response = file_get_contents($url);
        $data = json_decode($response);

        $translated = $data[0][0][0] ?? '';

        // If target was Serbian Latin, transliterate from Cyrillic
        if (needsTransliteration($targetLang)) {
            $translated = transliterateCyrillicToLatin($translated, $targetLang);
        }

        return str_replace('_', ' ', $translated);
    }

    function needsTransliteration(string $targetLang): bool
    {
        $languagesRequiringTransliteration = [
            'rs-Latn', // Serbian (Latin, Google only returns Cyrillic)
            'ba-Latn', // Bosnian Latin may sometimes return Cyrillic
            'az-Latn', // Edge cases
            'uz-Latn',
        ];

        return in_array($targetLang, $languagesRequiringTransliteration);
    }

    function transliterateCyrillicToLatin(string $text, string $langCode): string
    {
        $map = [];

        if (in_array($langCode, ['sr-Latn', 'ba-Latn'])) {
            // Serbian and Bosnian
            $map = [
                'Љ' => 'Lj', 'Њ' => 'Nj', 'Џ' => 'Dž', 'љ' => 'lj', 'њ' => 'nj', 'џ' => 'dž',
                'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Ђ' => 'Đ', 'Е' => 'E', 'Ж' => 'Ž', 'З' => 'Z',
                'И' => 'I', 'Ј' => 'J', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P',
                'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'Ћ' => 'Ć', 'У' => 'U', 'Ф' => 'F', 'Х' => 'H', 'Ц' => 'C', 'Ч' => 'Č', 'Ш' => 'Š',
                'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'ђ' => 'đ', 'е' => 'e', 'ж' => 'ž', 'з' => 'z',
                'и' => 'i', 'ј' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p',
                'р' => 'r', 'с' => 's', 'т' => 't', 'ћ' => 'ć', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'č', 'ш' => 'š',
            ];
        } elseif ($langCode === 'uz-Latn') {
            // Uzbek (Cyrillic to Latin)
            $map = [
                'А' => 'A', 'Б' => 'B', 'Д' => 'D', 'Э' => 'E', 'Ф' => 'F', 'Г' => 'G', 'Ҳ' => 'H', 'И' => 'I', 'Ж' => 'J',
                'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Қ' => 'Q', 'Р' => 'R', 'С' => 'S',
                'Ш' => 'Sh', 'Т' => 'T', 'У' => 'U', 'В' => 'V', 'Х' => 'X', 'Й' => 'Y', 'З' => 'Z', 'Ч' => 'Ch', 'Ў' => 'O‘',
                'Ю' => 'Yu', 'Я' => 'Ya', 'Ё' => 'Yo', 'Ц' => 'Ts', 'Ъ' => '', 'Ь' => '', 'Е' => 'Ye', 'НГ' => 'Ng',
                'а' => 'a', 'б' => 'b', 'д' => 'd', 'э' => 'e', 'ф' => 'f', 'г' => 'g', 'ҳ' => 'h', 'и' => 'i', 'ж' => 'j',
                'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'қ' => 'q', 'р' => 'r', 'с' => 's',
                'ш' => 'sh', 'т' => 't', 'у' => 'u', 'в' => 'v', 'х' => 'x', 'й' => 'y', 'з' => 'z', 'ч' => 'ch', 'ў' => 'o‘',
                'ю' => 'yu', 'я' => 'ya', 'ё' => 'yo', 'ц' => 'ts', 'ъ' => '', 'ь' => '', 'е' => 'ye', 'нг' => 'ng',
            ];
        } elseif ($langCode === 'az-Latn') {
            // Azerbaijani (Cyrillic to Latin)
            $map = [
                'А' => 'A', 'Б' => 'B', 'С' => 'S', 'Ч' => 'Ç', 'Д' => 'D', 'Ә' => 'Ə', 'Е' => 'E', 'Ф' => 'F',
                'Г' => 'Q', 'Һ' => 'H', 'Ы' => 'I', 'Ж' => 'J', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N',
                'О' => 'O', 'Ө' => 'Ö', 'П' => 'P', 'Р' => 'R', 'Ш' => 'Ş', 'Т' => 'T', 'У' => 'U', 'Ү' => 'Ü',
                'В' => 'V', 'Й' => 'Y', 'З' => 'Z',
                'а' => 'a', 'б' => 'b', 'с' => 's', 'ч' => 'ç', 'д' => 'd', 'ә' => 'ə', 'е' => 'e', 'ф' => 'f',
                'г' => 'q', 'һ' => 'h', 'ы' => 'ı', 'ж' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n',
                'о' => 'o', 'ө' => 'ö', 'п' => 'p', 'р' => 'r', 'ш' => 'ş', 'т' => 't', 'у' => 'u', 'ү' => 'ü',
                'в' => 'v', 'й' => 'y', 'з' => 'z',
            ];
        }

        return strtr($text, $map);
    }
}
