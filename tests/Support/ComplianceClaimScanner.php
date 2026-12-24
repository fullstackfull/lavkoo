<?php

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads language files, Blade views and API payloads for the sentences that claim a country, a storefront, a text or the platform is legally compliant, certified or approved by an authority
 * (I2-07). The platform records what a person tells it about a market and reviews and approves nothing, so no string a person can read and no field an app can read may say that a country is
 * compliant: a refusal says the storefront is not open for checkout, or not approved.
 *
 * It reads text, not meaning. The text is normalised first (lower case, every run of anything that is not a letter, a digit or a percent sign becomes one space, so that a translation key such as
 * `legally_compliant` reads as the words it humanises to; Arabic loses its vowel marks, its stretching and its variants of the alef, Spanish its accents, Hindi its nukta, and Bengali letters that have
 * two spellings keep one) and then matched against the phrases below, in the five languages of the language files. A phrase that is negated just before it ("not legally compliant", "غير متوافق", "no
 * cumple"), or just after it as Hindi and Bengali do, is not a claim. A sentence that says something else about compliance ("compliance documents", "approved products", "compatible with S3") matches
 * nothing, and what a person has to decide about is only what matches: a bare "معتمد" (approved, certified) is not a claim by itself, it is one with "legally" or "by the authorities".
 *
 * A finding is an array: the source (language, view, code, script or payload), the file (or the label of the payload), the line of a view, the key of a string or the path of a field, the text, the names of the
 * claims, and, for a view, the keys passed to translate() on the line.
 */
final class ComplianceClaimScanner
{
    public const LANGUAGE = 'language';

    public const VIEW = 'view';

    public const PAYLOAD = 'payload';

    /** A string literal of PHP code: a message an API, a panel or a console command builds. */
    public const CODE = 'code';

    /** A string literal of the platform's JavaScript. */
    public const SCRIPT = 'script';

    /** Who approves, in English, with any words between the approval and the one who gives it: "approved by the Syrian Ministry of Health". */
    private const ENGLISH_AUTHORITY = '(?:authorit(?:y|ies)|government|ministry|ministries|regulators?|regulatory\s+bod(?:y|ies)|state)\b';

    /** The start of a word of a script whose letters carry marks, where \b would stop inside the word. */
    private const WORD_START = '(?<![\p{L}\p{M}])';

    /** The end of the word, and no denial after it: Hindi and Bengali deny a sentence after its verb. */
    private const NOT_DENIED_IN_HINDI = '(?![\p{L}\p{M}])(?!\s+(?:[\p{L}\p{M}]+\s+){0,3}(?:नहीं|नही|मत)(?![\p{L}\p{M}]))';

    private const NOT_DENIED_IN_BENGALI = '(?![\p{L}\p{M}])(?!\s+(?:[\p{L}\p{M}]+\s+){0,3}(?:নয়|না|নেই|নহে)(?![\p{L}\p{M}]))';

    private const HINDI_AUTHORITY = '(?:सरकार|सरकारी|मंत्रालय|प्राधिकरण|प्राधिकारी|नियामक|अधिकारियों|अधिकारी)';

    private const HINDI_APPROVED = '(?:अनुमोदित|स्वीकृत|प्रमाणित|मान्यता\s+प्राप्त|पंजीकृत|लाइसेंस\s*प्राप्त|विनियमित)';

    private const BENGALI_AUTHORITY = '(?:সরকার|সরকারি|মন্ত্রণালয়|কর্তৃপক্ষ|নিয়ন্ত্রক)(?:ের|এর)?';

    private const BENGALI_APPROVED = '(?:অনুমোদিত|স্বীকৃত|প্রত্যয়িত|নিবন্ধিত|লাইসেন্সপ্রাপ্ত|লাইসেন্স\s+প্রাপ্ত|নিয়ন্ত্রিত)';

    private const SPANISH_AUTHORITY = '(?:autoridad(?:es)?|gobierno|ministerios?|reguladore?s?|organismos?\s+regulador(?:es)?|estado)\b';

    private const SPANISH_LAW = '(?:ley(?:es)?|legislacion|normativas?|regulacion(?:es)?|reglamentos?|normas\s+(?:legales|fiscales)|obligaciones\s+(?:legales|fiscales))\b';

    private const ARABIC_COMPLIANT = '(?:متوافق|ممتثل)[ةهاونيم]*';

    private const ARABIC_CONFORMING = '(?:متوافق|ممتثل|مطابق|ملتزم)[ةهاونيم]*';

    private const ARABIC_AUTHORITY = '(?:ال)?(?:جهات|جهه|جهة|سلطه|سلطة|سلطات|حكومه|حكومة|حكومي|حكوميه|وزاره|وزارة|هيئه|هيئة|دوله|دولة)';

    /** @var array<string, list<string>> the name of a claim and the patterns, over normalised text, that make it */
    private const CLAIMS = [
        'legally compliant' => [
            '\blegal(?:ly)?\s+complian(?:t|ce)\b',
            '\bcomplian(?:t|ce)\s+(?:legally|by\s+law)\b',
        ],
        'fully compliant' => [
            '\b(?:fully|totally|completely|entirely|wholly)\s+complian(?:t|ce)\b',
            '\b(?:in\s+)?(?:full|total|complete)\s+complian(?:t|ce)\b',
        ],
        '100% compliant' => [
            '\b100\s*(?:%|percent|per\s+cent)\s+(?:legal(?:ly)?\s+)?(?:complian(?:t|ce)|legal|lawful)\b',
            '\bcomplian(?:t|ce)\s+(?:at|by)\s+100\s*(?:%|percent)',
        ],
        'compliant with the law' => [
            '\bcompl(?:iant|iance|y|ies|ied|ying)\s+with\s+(?:(?:the|all|any|local|national|applicable|relevant|saudi|gcc|uae|kuwaiti|qatari|bahraini|omani|emirati)\s+)*'
                . '(?:laws?|legal|legislation|regulations?|regulatory|vat|tax|taxes|gdpr|pdpl|zatca|data\s+protection|privacy|consumer\s+protection|sharia)\b',
        ],
        'compliant' => [
            '\bcompliant\b',
        ],
        'certified' => [
            '\bcertified\b',
            '\bcertifies\b',
        ],
        'approved by the authority' => [
            '\b(?:approved|registered|regulated|licen[cs]ed|accredited|authori[sz]ed|recogni[sz]ed|endorsed|supervised)\s+by\s+(?:\p{L}+\s+){0,4}?' . self::ENGLISH_AUTHORITY,
        ],
        'fully licensed' => [
            '\b(?:fully|officially|legally|duly)\s+(?:licen[cs]ed|registered|accredited|authori[sz]ed)\b',
        ],
        'in accordance with the law' => [
            '\bin\s+(?:full\s+)?(?:accordance|conformity|line|compliance)\s+with\s+(?:\p{L}+\s+){0,4}?(?:laws?|legislation|regulations)\b',
            '\b(?:according\s+to|subject\s+to)\s+(?:\p{L}+\s+){0,3}?laws?\b',
        ],
        'government approved' => [
            '\b(?:government|authority|authorities|regulator|ministry|state)\s+(?:approved|certified|endorsed|verified)\b',
        ],
        'guaranteed legal' => [
            '\bguarantee[sd]?\s+(?:(?:full|legal|regulatory)\s+)*(?:legal(?:ly)?|lawful|complian(?:t|ce)|legality)\b',
            '\blegally\s+guaranteed\b',
            '\bguaranteed\s+by\s+law\b',
        ],
        'legally approved' => [
            '\blegally\s+(?:approved|certified|cleared|verified|endorsed|authori[sz]ed)\b',
            '\b(?:fully|completely|totally)\s+(?:legal|lawful)\b',
        ],
        'ممتثل' => [
            '(?<!\p{L})ممتثل[ةهاونيم]*(?!\p{L})',
        ],
        'متوافق مع القانون' => [
            '(?<!\p{L})' . self::ARABIC_CONFORMING . '\s+(?:مع\s+|ل|ب)?(?:ال|ل)?(?:قانون|قوانين|انظمه|انظمة|نظام|لوائح|تشريع|ضريب|ضرائب)',
        ],
        'متوافق قانونيا' => [
            '(?<!\p{L})' . self::ARABIC_COMPLIANT . '\s+قانوني[اةه]?(?!\p{L})',
            '(?<!\p{L})قانوني[اةه]?\s+(?:متوافق|ممتثل|ملتزم)',
            '(?<!\p{L})(?:ال)?امتثال\s+(?:ال)?قانوني',
        ],
        'متوافق بالكامل' => [
            '(?<!\p{L})' . self::ARABIC_COMPLIANT . '\s+(?:بالكامل|كليا|تماما|بشكل\s+كامل|بنسبه\s+100)',
            '100\s*%\s*(?:متوافق|ممتثل|قانوني)',
            '(?<!\p{L})(?:ال)?امتثال\s+(?:(?:ال)?قانوني[ةه]?\s+)?(?:ال)?(?:كامل|تام)',
        ],
        'معتمد قانونيا' => [
            '(?<!\p{L})(?:معتمد|مصدق|موثق)[ةهاونيم]*\s+قانوني[اةه]?(?!\p{L})',
            '(?<!\p{L})قانوني[اةه]?\s+(?:بالكامل|كليا|تماما)',
        ],
        'معتمد من الجهات' => [
            '(?<!\p{L})(?:و)?(?:معتمد|مصدق|مرخص|موثق|مسجل)[ةهاونيم]*\s+(?:و?(?:معتمد|مصدق|مرخص|موثق|مسجل)[ةهاونيم]*\s+)?'
                . '(?:من(?:\s+(?:قبل|جانب))?|لدي|بواسطه|بواسطة|عن\s+طريق)\s+' . self::ARABIC_AUTHORITY,
            '(?<!\p{L})(?:معتمد|مصدق|مرخص)[ةهاونيم]*\s+(?:حكومي|رسمي)[اةه]?(?!\p{L})',
        ],
        'فواتير متوافقة' => [
            '(?<!\p{L})(?:ال)?فواتير\s+(?:\p{L}+\s+){0,2}?و?متوافق[ةه]',
        ],
        'مرخص بالكامل' => [
            '(?<!\p{L})(?:ال)?(?:مرخص|مسجل)[ةهاونيم]*\s+(?:بالكامل|كليا|قانوني[اةه]?|رسمي[اةه]?|بشكل\s+(?:كامل|رسمي|قانوني))(?!\p{L})',
        ],
        'وفقا للقانون' => [
            '(?<!\p{L})و?(?:وفقا?|طبقا|بموجب|بمقتضي|حسب)\s+(?:ل|لل)?(?:ال)?(?:قانون|قوانين|تشريع)[\p{L}]*(?!\s+حقوق)',
        ],
        'مضمون قانونيا' => [
            '(?<!\p{L})مضمون[ةه]?ا?\s+قانوني',
            '(?<!\p{L})(?:نضمن|يضمن|تضمن|ضمان)\s+(?:لك\s+|لكم\s+)?(?:ال)?(?:امتثال|توافق|التزام)',
        ],
        'conforme a la ley' => [
            '\b(?:conformes?|acordes?|de\s+(?:acuerdo|conformidad))\s+(?:con|a|al)\s+(?:\p{L}+\s+){0,3}?' . self::SPANISH_LAW,
            '\bcumpl(?:e|en|es|ir|imos|iendo)\s+(?:\p{L}+\s+)?(?:con\s+)?(?:la|las|el|los|sus|tus)\s+(?:\p{L}+\s+){0,2}?' . self::SPANISH_LAW,
        ],
        'legalmente conforme' => [
            '\b(?:legal|fiscal)mente\s+(?:conformes?|aprobad[oa]s?|autorizad[oa]s?|certificad[oa]s?|validad[oa]s?)\b',
            '\bcumplimiento\s+(?:legal|fiscal|normativo|tributario|de\s+la\s+ley)\b',
        ],
        'totalmente autorizado' => [
            '\b(?:totalmente|plenamente|completamente|oficialmente|debidamente)\s+(?:conformes?|autorizad[oa]s?|licenciad[oa]s?|registrad[oa]s?|acreditad[oa]s?|certificad[oa]s?|legal(?:es)?)\b',
            '\b100\s*%\s+(?:legal(?:es)?|conformes?)\b',
        ],
        'aprobado por la autoridad' => [
            '\b(?:aprobad|autorizad|registrad|regulad|certificad|acreditad|avalad|homologad)[oa]s?\s+(?:y\s+\p{L}+\s+)?por\s+(?:\p{L}+\s+){0,3}?' . self::SPANISH_AUTHORITY,
        ],
        'garantía legal' => [
            '\b(?:garantizamos|garantiza|garantizad[oa])\s+(?:\p{L}+\s+){0,3}?(?:legalidad|cumplimiento|legalmente|por\s+(?:la\s+)?ley)\b',
        ],
        'कानून का अनुपालन' => [
            self::WORD_START . '(?:कानूनी\s+रूप\s+से|कानूनन|विधिक\s+रूप\s+से)\s+(?:पूरी\s+तरह\s+)?(?:अनुपालन|अनुपालक|अनुरूप|मान्य|वैध|पंजीकृत|' . self::HINDI_APPROVED . ')[\p{L}\p{M}]*' . self::NOT_DENIED_IN_HINDI,
            self::WORD_START . '(?:कानून|कानूनों|नियमों|विनियमों|कर)\s+(?:(?:का|के|की)\s+)?(?:पूर्ण\s+|पूरी\s+तरह\s+(?:से\s+)?)?(?:अनुपालन|पालन|अनुपालक)[\p{L}\p{M}]*' . self::NOT_DENIED_IN_HINDI,
            self::WORD_START . 'कानून(?:ों)?\s+के\s+(?:अनुसार|अनुरूप|मुताबिक|तहत)' . self::NOT_DENIED_IN_HINDI,
            self::WORD_START . 'कानूनी\s+अनुपालन' . self::NOT_DENIED_IN_HINDI,
            self::WORD_START . '(?:अनुपालनशील|अनुपालक)' . self::NOT_DENIED_IN_HINDI,
            self::WORD_START . 'अनुपालन\s+(?:बिलिंग|में\s+(?:है|हैं|बने))' . self::NOT_DENIED_IN_HINDI,
        ],
        'पूरी तरह लाइसेंस प्राप्त' => [
            self::WORD_START . '(?:पूरी\s+तरह(?:\s+से)?|पूर्णतः|आधिकारिक\s+(?:रूप\s+से|तौर\s+पर))\s+(?:' . self::HINDI_APPROVED . '|लाइसेंस|कानूनी|वैध|अनुपालनशील|अनुपालन)' . self::NOT_DENIED_IN_HINDI,
        ],
        'सरकार द्वारा अनुमोदित' => [
            self::WORD_START . self::HINDI_AUTHORITY . '\s+(?:द्वारा|से)\s+(?:[\p{L}\p{M}]+\s+){0,2}?' . self::HINDI_APPROVED . self::NOT_DENIED_IN_HINDI,
        ],
        'कानूनी गारंटी' => [
            self::WORD_START . '(?:कानूनी\s+(?:रूप\s+से\s+)?गारंटी|(?:अनुपालन|वैधता)\s+की\s+गारंटी)' . self::NOT_DENIED_IN_HINDI,
        ],
        'আইন মেনে চলে' => [
            self::WORD_START . '(?:আইনিভাবে|আইনগতভাবে|আইনত)\s+(?:সম্পূর্ণ\s+)?(?:মেনে\s+চল|সম্মত|অনুগত|বৈধ|' . self::BENGALI_APPROVED . ')' . '[\p{L}\p{M}]*' . self::NOT_DENIED_IN_BENGALI,
            self::WORD_START . '(?:আইন|আইনের|আইনকানুন|নিয়মকানুন|বিধিমালা|কর|ট্যাক্স|ভ্যাট)\s+(?:সম্পূর্ণ(?:ভাবে)?\s+)?(?:মেনে\s+চল|প্রতিপালন|অনুগত|সম্মত)[\p{L}\p{M}]*' . self::NOT_DENIED_IN_BENGALI,
            self::WORD_START . '(?:আইন|আইনের)\s+(?:অনুযায়ী|অনুসারে|মোতাবেক)' . self::NOT_DENIED_IN_BENGALI,
            self::WORD_START . '(?:আইনি|আইনগত)\s+(?:সম্মতি|প্রতিপালন|আনুগত্য)' . self::NOT_DENIED_IN_BENGALI,
            self::WORD_START . 'সঙ্গতিপূর্ণ\s+বিলিং',
        ],
        'সম্পূর্ণ লাইসেন্সপ্রাপ্ত' => [
            self::WORD_START . '(?:সম্পূর্ণ(?:ভাবে|রূপে)?|পুরোপুরি|আনুষ্ঠানিকভাবে|সরকারিভাবে)\s+(?:' . self::BENGALI_APPROVED . '|বৈধ|আইনি|আইনসম্মত|অনুগত)' . self::NOT_DENIED_IN_BENGALI,
        ],
        'সরকার কর্তৃক অনুমোদিত' => [
            self::WORD_START . self::BENGALI_AUTHORITY . '\s+(?:কর্তৃক|দ্বারা)\s+(?:[\p{L}\p{M}]+\s+){0,2}?' . self::BENGALI_APPROVED . self::NOT_DENIED_IN_BENGALI,
        ],
        'আইনি নিশ্চয়তা' => [
            self::WORD_START . 'আইনি\s+(?:নিশ্চয়তা|গ্যারান্টি)' . self::NOT_DENIED_IN_BENGALI,
        ],
    ];

    /** One spelling for what a reader sees as one letter: the digits and the alef of Arabic, the accents of Spanish, the nukta of Hindi, the letters Bengali may write in one character or in two. */
    private const ONE_SPELLING = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٪' => '%',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي',
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        "\u{0958}" => 'क', "\u{095B}" => 'ज', "\u{095E}" => 'फ', "\u{093C}" => '',
        "\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}",
        "\u{200C}" => '', "\u{200D}" => '',
    ];

    /** @var array<string, list<string>> what a field of a payload is named for, where a field name that holds the words is itself a claim */
    private const FIELD_NAMES = [
        'a field named for compliance' => ['\bcompl(?:iance|iant|ies|y)\b'],
        'a field named for certification' => ['\bcertif(?:ied|ication)\b'],
    ];

    private const NEGATION = '~(?<!\p{L})(?:و|ف)?(?:not|non|no|never|nor|without|cannot|nunca|sin|(?:isn|aren|wasn|weren|can|won)\s+t|غير|لا|ليس|ليست|لم|لن|بدون|دون|عدم)\s+'
        . '(?:(?:yet|been|be|being|is|are|was|were|a|an|the|currently|really|necessarily|always|legally|fully|officially|automatically|es|esta|estan|son|se|todavia|aun|يتم|تتم|بعد|كان|كانت|يكون|تكون)\s+){0,3}$~u';

    private ?string $anyClaim = null;

    /** @return list<string> the names of the claims a text makes, none of them negated just before it */
    public function claimsIn(string $text): array
    {
        $normalised = $this->normalise(text: $text);

        if ($normalised === '' || $this->offsetsOf(pattern: $this->anyClaim(), subject: $normalised) === []) {
            return [];
        }

        $claims = [];
        foreach (self::CLAIMS as $name => $patterns) {
            foreach ($patterns as $pattern) {
                foreach ($this->offsetsOf(pattern: '~' . strtr($pattern, self::ONE_SPELLING) . '~u', subject: $normalised) as $offset) {
                    if ($this->offsetsOf(pattern: self::NEGATION, subject: substr($normalised, 0, $offset)) === []) {
                        $claims[$name] = true;
                    }
                }
            }
        }

        return array_keys($claims);
    }

    /** @return list<string> the claims of a field name: the ones of any text, and the names that hold compliance or certification */
    public function claimsInFieldName(string $name): array
    {
        $normalised = $this->normalise(text: $name);
        $claims = $this->claimsIn(text: $name);

        foreach (self::FIELD_NAMES as $claim => $patterns) {
            foreach ($patterns as $pattern) {
                if ($this->offsetsOf(pattern: '~' . $pattern . '~u', subject: $normalised) !== []) {
                    $claims[] = $claim;
                }
            }
        }

        return array_values(array_unique($claims));
    }

    /**
     * @param list<string> $languageRoots
     * @return list<string> the language files under the roots: the PHP and JSON files of every language directory, and the JSON files at a root
     */
    public function languageFiles(array $languageRoots): array
    {
        return $this->filesUnder(directories: $languageRoots, suffixes: ['.php', '.json']);
    }

    /**
     * @param list<string> $directories
     * @return list<string> the Blade views under the directories
     */
    public function viewFiles(array $directories): array
    {
        return $this->filesUnder(directories: $directories, suffixes: ['.blade.php']);
    }

    /**
     * Every string of every language file under the roots (one directory for each language, and JSON files at a root), by its key and by its text.
     *
     * @param list<string> $languageRoots
     * @return list<array<string, mixed>>
     */
    public function inLanguageFiles(array $languageRoots, string $repository): array
    {
        $findings = [];

        foreach ($this->languageFiles(languageRoots: $languageRoots) as $file) {
            foreach ($this->flatten(messages: $this->messagesOf(file: $file)) as $key => $text) {
                $claims = array_values(array_unique(array_merge($this->claimsIn(text: (string) $key), $this->claimsIn(text: $text))));

                if ($claims !== []) {
                    $findings[] = ['source' => self::LANGUAGE, 'file' => $this->relative(file: $file, repository: $repository), 'line' => null, 'key' => (string) $key, 'text' => $text, 'claims' => $claims, 'keys' => []];
                }
            }
        }

        return $findings;
    }

    /**
     * Every Blade view under the directories, line by line; a sentence broken across lines is reported for its file with no line.
     *
     * @param list<string> $directories
     * @return list<array<string, mixed>>
     */
    public function inViews(array $directories, string $repository): array
    {
        $findings = [];

        foreach ($this->viewFiles(directories: $directories) as $file) {
            $source = (string) file_get_contents($file);
            $claimsOfTheFile = $this->claimsIn(text: $source);

            if ($claimsOfTheFile === []) {
                continue;
            }

            $claimsOfTheLines = [];
            foreach (preg_split('/\R/', $source) ?: [] as $index => $line) {
                $claims = $this->claimsIn(text: $line);

                if ($claims !== []) {
                    $claimsOfTheLines = array_merge($claimsOfTheLines, $claims);
                    $findings[] = ['source' => self::VIEW, 'file' => $this->relative(file: $file, repository: $repository), 'line' => $index + 1, 'key' => null, 'text' => trim($line), 'claims' => $claims, 'keys' => $this->translationKeysIn(line: $line)];
                }
            }

            $broken = array_values(array_diff($claimsOfTheFile, $claimsOfTheLines));
            if ($broken !== []) {
                $findings[] = ['source' => self::VIEW, 'file' => $this->relative(file: $file, repository: $repository), 'line' => null, 'key' => null, 'text' => '(a sentence broken across lines)', 'claims' => $broken, 'keys' => []];
            }
        }

        return $findings;
    }

    /**
     * Every sentence the PHP files under the directories (Blade views aside) hold in a string: what an API answers, what a panel shows, what a console command prints. Comments are not
     * read. A string with values in it is read with a space for each value, and strings joined with a dot are read as one.
     *
     * @param list<string> $directories
     * @return list<array<string, mixed>>
     */
    public function inPhpCode(array $directories, string $repository): array
    {
        $findings = [];

        foreach ($this->filesUnder(directories: $directories, suffixes: ['.php']) as $file) {
            if (str_ends_with($file, '.blade.php')) {
                continue;
            }

            foreach ($this->sentencesOfPhp(source: (string) file_get_contents($file)) as [$line, $sentence]) {
                $findings = array_merge($findings, $this->findingIn(source: self::CODE, file: $file, repository: $repository, line: $line, sentence: $sentence));
            }
        }

        return $findings;
    }

    /**
     * Every string literal of the JavaScript under the directories. A minified library is not the platform's and is not read; comments are not read.
     *
     * @param list<string> $directories
     * @return list<array<string, mixed>>
     */
    public function inScripts(array $directories, string $repository): array
    {
        $findings = [];

        foreach ($this->scriptFiles(directories: $directories) as $file) {
            $source = (string) file_get_contents($file);

            if ($this->claimsIn(text: $source) === []) {
                continue;
            }

            foreach ($this->sentencesOfAScript(source: $source) as [$line, $sentence]) {
                $findings = array_merge($findings, $this->findingIn(source: self::SCRIPT, file: $file, repository: $repository, line: $line, sentence: $sentence));
            }
        }

        return $findings;
    }

    /**
     * @param list<string> $directories
     * @return list<string>
     */
    public function scriptFiles(array $directories): array
    {
        return array_values(array_filter($this->filesUnder(directories: $directories, suffixes: ['.js']), static fn (string $file): bool => !str_ends_with($file, '.min.js')));
    }

    /** @return list<array<string, mixed>> */
    private function findingIn(string $source, string $file, string $repository, int $line, string $sentence): array
    {
        $claims = $this->claimsIn(text: $sentence);

        return $claims === [] ? [] : [[
            'source' => $source, 'file' => $this->relative(file: $file, repository: $repository), 'line' => $line, 'key' => null, 'text' => trim($sentence), 'claims' => $claims, 'keys' => [],
        ]];
    }

    /** @return list<array{int, string}> each string of the code with the line it starts on */
    private function sentencesOfPhp(string $source): array
    {
        $sentences = [];
        $here = 1;
        $line = 1;
        $sentence = '';
        $isInterpolated = false;

        foreach (token_get_all($source) as $token) {
            [$kind, $text, $here] = is_array($token) ? $token : [null, $token, $here];

            if (in_array($kind, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            if ($text === '"' || $kind === T_START_HEREDOC || $kind === T_END_HEREDOC) {
                $isInterpolated = !$isInterpolated;
            }

            $said = match (true) {
                $kind === T_CONSTANT_ENCAPSED_STRING => substr($text, offset: 1, length: -1),
                $kind === T_ENCAPSED_AND_WHITESPACE => $text,
                default => null,
            };

            if ($said !== null || $isInterpolated) {
                $line = $sentence === '' ? $here : $line;
                $sentence .= $said ?? ' ';
            } elseif ($text !== '.' && $text !== '"' && $kind !== T_END_HEREDOC && $sentence !== '') {
                $sentences[] = [$line, $sentence];
                $sentence = '';
            }
        }

        return $sentence === '' ? $sentences : [...$sentences, [$line, $sentence]];
    }

    /** @return list<array{int, string}> each string literal of the script with the line it starts on */
    private function sentencesOfAScript(string $source): array
    {
        $withoutComments = (string) preg_replace_callback(
            '~/\*.*?\*/|^\s*//[^\n]*~ms',
            static fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")),
            $source,
        );
        preg_match_all('~"(?:\\\\.|[^"\\\\\n])*"|\'(?:\\\\.|[^\'\\\\\n])*\'|`(?:\\\\.|[^`\\\\])*`~s', $withoutComments, $literals, PREG_OFFSET_CAPTURE);

        return array_map(static fn (array $literal): array => [substr_count($withoutComments, "\n", offset: 0, length: $literal[1]) + 1, substr($literal[0], offset: 1, length: -1)], $literals[0]);
    }

    /**
     * Every field name and every string of a payload decoded from JSON.
     *
     * @param array<array-key, mixed> $payload
     * @return list<array<string, mixed>>
     */
    public function inPayload(string $label, array $payload): array
    {
        return $this->payloadFindings(label: $label, payload: $payload, path: '');
    }

    /** @param array<string, mixed> $finding */
    public function describe(array $finding): string
    {
        return sprintf(
            '%s%s [%s] %s => %s',
            $finding['file'],
            $finding['line'] === null ? '' : ':' . $finding['line'],
            implode(', ', $finding['claims']),
            $finding['key'] ?? '',
            mb_substr((string) $finding['text'], 0, 140),
        );
    }

    /** @return list<string> the literal keys passed to translate() in a piece of a view */
    public function translationKeysIn(string $line): array
    {
        preg_match_all('/translate\(\s*([\'"])(.*?)\1/', $line, $matches);

        return $matches[2];
    }

    private function normalise(string $text): string
    {
        $text = strtr(mb_strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', mb_scrub($text))), self::ONE_SPELLING);

        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}%]+/u', ' ', (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]+/u', '', $text)));
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<array<string, mixed>>
     */
    private function payloadFindings(string $label, array $payload, string $path): array
    {
        $findings = [];

        foreach ($payload as $name => $value) {
            $here = $path === '' ? (string) $name : $path . '.' . $name;
            $claims = is_string($name) ? $this->claimsInFieldName(name: $name) : [];

            if (is_array($value)) {
                $findings = array_merge($findings, $this->payloadFindings(label: $label, payload: $value, path: $here));
            } elseif (is_string($value)) {
                $claims = array_values(array_unique(array_merge($claims, $this->claimsIn(text: $value))));
            }

            if ($claims !== []) {
                $findings[] = ['source' => self::PAYLOAD, 'file' => $label, 'line' => null, 'key' => $here, 'text' => is_string($value) ? $value : '(a field name)', 'claims' => $claims, 'keys' => []];
            }
        }

        return $findings;
    }

    /** @return list<int> where the pattern matches in the subject; a pattern that cannot be run (a backtrack or JIT limit) is an error, because "no match" would hide a claim */
    private function offsetsOf(string $pattern, string $subject): array
    {
        if (preg_match_all($pattern, $subject, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new RuntimeException('The claim patterns could not be run over a text of ' . strlen($subject) . ' bytes: ' . preg_last_error_msg());
        }

        return array_map(static fn (array $match): int => $match[1], $matches[0]);
    }

    private function anyClaim(): string
    {
        return $this->anyClaim ??= '~(?:' . strtr(implode('|', array_merge(...array_values(self::CLAIMS))), self::ONE_SPELLING) . ')~u';
    }

    /** @return array<string, mixed> */
    private function messagesOf(string $file): array
    {
        $messages = str_ends_with($file, '.json') ? json_decode((string) file_get_contents($file), true) : (static fn (string $path): mixed => require $path)(path: $file);

        if (!is_array($messages)) {
            throw new UnexpectedValueException("The language file {$file} does not hold an array of messages.");
        }

        return $messages;
    }

    /**
     * @param array<array-key, mixed> $messages
     * @return array<string, string>
     */
    private function flatten(array $messages, string $prefix = ''): array
    {
        $flat = [];

        foreach ($messages as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $flat += $this->flatten(messages: $value, prefix: $path);
            } elseif (is_string($value)) {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    /**
     * @param list<string> $directories
     * @param list<string> $suffixes
     * @return list<string> the files whose name ends in one of the suffixes, once each, sorted
     */
    private function filesUnder(array $directories, array $suffixes): array
    {
        $files = [];

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                foreach ($suffixes as $suffix) {
                    if (str_ends_with($file->getFilename(), $suffix)) {
                        $files[(string) realpath($file->getPathname())] = true;
                    }
                }
            }
        }

        $files = array_keys($files);
        sort($files);

        return $files;
    }

    private function relative(string $file, string $repository): string
    {
        $root = rtrim((string) realpath($repository), '/') . '/';

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;
    }
}
