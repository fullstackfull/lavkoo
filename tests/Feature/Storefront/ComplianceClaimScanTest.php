<?php

namespace Tests\Feature\Storefront;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ComplianceClaimScanner;

/**
 * I2-07 criteria 0 and 4: no string a person can read says a country is legally compliant, and a test scans the language files and the views for such claims (the readiness answers an API returns are
 * scanned in ComplianceClaimPayloadsTest). The platform records what a person tells it about a market and reviews and approves nothing, so a refusal says a storefront is not open for checkout, or not
 * approved, and nothing says it is compliant, certified or approved by an authority.
 *
 * What is read: every PHP and JSON file of every language directory under resources/lang and under the lang directory of a module (by the key of each string, which translate() shows when a text is
 * missing, and by its text), every Blade view under resources/views, resources/themes (the customer storefront) and Modules/<module>/resources/views, line by line, every string of the PHP code of app,
 * Modules, routes, config and database (which is where an API builds a message, an alert its sentence and a console command what it prints), and every string of the JavaScript the platform serves,
 * minified libraries aside. The phrases are in Tests\Support\ComplianceClaimScanner, in the five languages of the language files; each is proved below on sentences that must be flagged and on
 * sentences that must not, and the walkers are proved on a tree of fixtures. It needs no database.
 *
 * What the refusals say: the English and the Arabic text of the refusal of a sale and of the maintenance message are pinned by what they say (not open for checkout, under maintenance), so that a refusal
 * cannot be reworded into one that says nothing or says the storefront is open. Both are also read through the real routes in ComplianceClaimPayloadsTest.
 *
 * No claim is tolerated. The four sentences of the tax setup help that made one say what the setting does now, and a sentence that promised it again would fail here in any of the languages. A legitimate
 * occurrence (a disclaimer that says the text is not legal advice) goes to LEGITIMATE with the reason; today there is none.
 *
 * Not covered: what an operator types into the database (a page, a legal text, a message to customers, a setting). That text is the words of the person who wrote it, the platform repeats it and does not
 * say it, and no test over the source can read it. The Flutter apps are other repositories, and each has a test of its own over its language files.
 */
class ComplianceClaimScanTest extends TestCase
{
    private const WHAT_TO_DO = 'The platform records what a person tells it about a market and reviews and approves nothing: say that a storefront is not open for checkout, or not approved, or say nothing (I2-07). '
        . 'A sentence that is not a claim but matches one is decided here: add it to LEGITIMATE with the reason. A claim is never tolerated: it is worded again.';

    /**
     * Occurrences that match a phrase and are not a claim, each with the reason: a disclaimer, a quotation of what the platform does not say: the key of the string in the
     * language files, the texts it has in any language, the claims it matches, the views that show it and why it is none.
     *
     * @var list<array{key: string, texts: list<string>, claims: list<string>, views: list<string>, reason: string}>
     */
    private const LEGITIMATE = [];

    /** @var list<array<string, mixed>>|null */
    private static ?array $languageFindings = null;

    /** @var list<array<string, mixed>>|null */
    private static ?array $viewFindings = null;

    /** The four sentences this scan was written over, in every language they had: none of them may come back. */
    private const PROMISES_THAT_WERE_TAKEN_BACK = [
        'Ensure your restaurant stays legally compliant.',
        'নিশ্চিত করুন যে আপনার রেস্তোরাঁ আইনিভাবে মেনে চলছে।',
        'सुनिश्चित करें कि आपका रेस्तरां कानूनी रूप से अनुपालनशील रहे।',
        'تأكد من أن مطعمك يظل متوافقًا مع القانون.',
        'Add your tin number upload the certificate and set the expiry date to stay tax compliant',
        'আপনার টিন নম্বর যোগ করুন সার্টিফিকেট আপলোড করুন এবং ট্যাক্স অনুগত থাকার মেয়াদ শেষ হওয়ার তারিখ সেট করুন',
        'अपना टिन नंबर जोड़ें, प्रमाणपत्र अपलोड करें और कर अनुपालन में बने रहने के लिए समाप्ति तिथि निर्धारित करें',
        'أضف رقمك القصديري وقم بتحميل الشهادة وحدد تاريخ انتهاء الصلاحية لتظل متوافقًا مع الضرائب',
        'You can apply VAT/Taxes order-wise, product-wise, category-wise, ensuring accurate and compliant billing across all operations.',
        'يمكنك تطبيق ضريبة القيمة المضافة/الضرائب حسب الطلب، حسب المنتج، حسب الفئة، مما يضمن إعداد فواتير دقيقة ومتوافقة عبر جميع العمليات.',
        'আপনি অর্ডার অনুযায়ী ট্যাক্স প্রয়োগ করতে পারেন এবং রিজার্ভেশন ফি সমস্ত ক্রিয়াকলাপে সঠিক এবং সঙ্গতিপূর্ণ বিলিং নিশ্চিত করে।',
        'आप ऑर्डर-वार कर लागू कर सकते हैं, जिससे सभी कार्यों में सटीक और अनुपालन बिलिंग सुनिश्चित हो सके।',
    ];

    private ?string $fixtureRoot = null;

    protected function tearDown(): void
    {
        if ($this->fixtureRoot !== null) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->fixtureRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($this->fixtureRoot);
            $this->fixtureRoot = null;
        }

        parent::tearDown();
    }

    private static function repository(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return list<string> */
    private static function viewRoots(): array
    {
        return array_merge(
            [self::repository() . '/resources/views', self::repository() . '/resources/themes'],
            glob(self::repository() . '/Modules/*/[Rr]esources/views', GLOB_ONLYDIR) ?: [],
        );
    }

    /** @return list<string> */
    private static function languageRoots(): array
    {
        return array_merge(
            [self::repository() . '/resources/lang'],
            glob(self::repository() . '/Modules/*/lang', GLOB_ONLYDIR) ?: [],
            glob(self::repository() . '/Modules/*/[Rr]esources/lang', GLOB_ONLYDIR) ?: [],
        );
    }

    /** @return list<array<string, mixed>> */
    private static function languageFindings(): array
    {
        return self::$languageFindings ??= (new ComplianceClaimScanner())->inLanguageFiles(languageRoots: self::languageRoots(), repository: self::repository());
    }

    /** @return list<array<string, mixed>> */
    private static function viewFindings(): array
    {
        return self::$viewFindings ??= (new ComplianceClaimScanner())->inViews(directories: self::viewRoots(), repository: self::repository());
    }

    /** @return list<string> where the platform's PHP builds what a person reads */
    private static function codeRoots(): array
    {
        return array_map(static fn (string $directory): string => self::repository() . '/' . $directory, ['app', 'Modules', 'routes', 'config', 'database']);
    }

    /** @return list<string> */
    private static function scriptRoots(): array
    {
        return array_map(static fn (string $directory): string => self::repository() . '/' . $directory, ['public', 'resources', 'Modules']);
    }

    /**
     * @param list<array<string, mixed>> $findings
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>> the findings no entry tolerates
     */
    private function untolerated(array $findings, array $entries): array
    {
        return array_values(array_filter($findings, fn (array $finding): bool => !$this->isTolerated(finding: $finding, entries: $entries)));
    }

    /**
     * A string is tolerated by the entry that names its key and holds its text, when it claims nothing the entry does not name; a line of a view by the entry that lists the view and the key it passes to
     * translate().
     *
     * @param array<string, mixed> $finding
     * @param list<array<string, mixed>> $entries
     */
    private function isTolerated(array $finding, array $entries): bool
    {
        foreach ($entries as $entry) {
            if (array_diff($finding['claims'], $entry['claims']) !== []) {
                continue;
            }

            $isNamed = match ($finding['source']) {
                ComplianceClaimScanner::LANGUAGE => $finding['key'] === $entry['key'] && in_array($finding['text'], $entry['texts'], true),
                ComplianceClaimScanner::VIEW => in_array($finding['file'], $entry['views'], true) && in_array($entry['key'], $finding['keys'], true),
                default => false,
            };

            if ($isNamed) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array<string, mixed>> $findings @return list<string> */
    private function described(array $findings): array
    {
        $scanner = new ComplianceClaimScanner();

        return array_map(static fn (array $finding): string => $scanner->describe(finding: $finding), $findings);
    }

    /** @return string a directory of fixtures that the test removes when it ends */
    private function fixtureTree(array $files): string
    {
        $this->fixtureRoot = sys_get_temp_dir() . '/claim_scan_' . bin2hex(random_bytes(6));

        foreach ($files as $path => $contents) {
            if (!is_dir(dirname($this->fixtureRoot . '/' . $path))) {
                mkdir(dirname($this->fixtureRoot . '/' . $path), 0777, true);
            }
            file_put_contents($this->fixtureRoot . '/' . $path, $contents);
        }

        return $this->fixtureRoot;
    }

    #[DataProvider('sentencesThatClaimCompliance')]
    public function test_the_scan_flags_a_sentence_that_claims_compliance(string $sentence, string $claim): void
    {
        $this->assertContains($claim, (new ComplianceClaimScanner())->claimsIn(text: $sentence));
    }

    public static function sentencesThatClaimCompliance(): array
    {
        return [
            'legally compliant' => ['This country is legally compliant.', 'legally compliant'],
            'in capitals' => ['LEGALLY COMPLIANT', 'legally compliant'],
            'a translation key' => ['ensure_your_restaurant_stays_legally_compliant.', 'legally compliant'],
            'with a hyphen' => ['The Kuwait storefront is legally-compliant', 'legally compliant'],
            'legal compliance guaranteed' => ['Guaranteed legal compliance', 'guaranteed legal'],
            'fully compliant' => ['The Kuwait storefront is fully compliant.', 'fully compliant'],
            'in full compliance' => ['Operating in full compliance', 'fully compliant'],
            'a hundred per cent' => ['100% compliant storefront', '100% compliant'],
            'a hundred percent spelled out' => ['100 percent compliant', '100% compliant'],
            'compliant with the law' => ['Compliant with the law of Qatar', 'compliant with the law'],
            'compliant with a regulation' => ['Compliant with VAT regulations', 'compliant with the law'],
            'complies with the regulations' => ['Complies with local regulations', 'compliant with the law'],
            'compliant' => ['Kuwait: compliant', 'compliant'],
            'stay tax compliant' => ['to stay tax compliant', 'compliant'],
            'certified' => ['Certified by the ministry', 'certified'],
            'certified text' => ['Certified legal texts', 'certified'],
            'approved by the authority' => ['Approved by the authority', 'approved by the authority'],
            'approved by the government' => ['Approved by the government of Oman', 'approved by the authority'],
            'government approved' => ['Government-approved texts', 'government approved'],
            'a regulator approved' => ['Regulator approved', 'government approved'],
            'guaranteed to be legal' => ['Guaranteed by law', 'guaranteed legal'],
            'we guarantee legal' => ['We guarantee legal use', 'guaranteed legal'],
            'legally approved' => ['This market is legally approved', 'legally approved'],
            'fully legal' => ['Fully legal in the UAE', 'legally approved'],
            'a negation that is not just before the claim' => ['This text does not make you legally compliant', 'legally compliant'],
            'a negation of something else' => ['Not only legally compliant but also certified', 'legally compliant'],
            'in accordance with a law' => ['We operate in accordance with the laws of Qatar', 'in accordance with the law'],
            'in accordance with the laws of a country, adjective first' => ['A platform operating in accordance with Syrian laws', 'in accordance with the law'],
            'in line with regulations' => ['Everything is sold in line with local regulations', 'in accordance with the law'],
            'subject to the law of a country' => ['This policy is subject to applicable Syrian laws', 'in accordance with the law'],
            'fully licensed' => ['We are a fully licensed platform', 'fully licensed'],
            'officially licensed' => ['Officially Licensed Platform', 'fully licensed'],
            'approved by a ministry with an adjective' => ['All products are registered and approved by the Syrian Ministry of Health', 'approved by the authority'],
            'registered by an authority' => ['Registered by the Kuwaiti food authority', 'approved by the authority'],
            'regulated by a regulator' => ['Regulated by the national regulator', 'approved by the authority'],
            'arabic: legally compliant' => ['هذا المتجر متوافق قانونيا', 'متوافق قانونيا'],
            'arabic: legally compliant with the vowel marks' => ['النص متوافق قانونيًا', 'متوافق قانونيا'],
            'arabic: compliant' => ['المتجر ممتثل لجميع الأنظمة', 'ممتثل'],
            'arabic: compliant with the digits of the arabic script' => ['ممتثل ١٠٠٪', 'ممتثل'],
            'arabic: compliant with the law' => ['تأكد من أن مطعمك يظل متوافقًا مع القانون.', 'متوافق مع القانون'],
            'arabic: compliant with the regulations' => ['السوق متوافق مع اللوائح', 'متوافق مع القانون'],
            'arabic: compliant with the tax' => ['المتجر متوافق مع ضريبة القيمة المضافة', 'متوافق مع القانون'],
            'arabic: conforming to the law' => ['السوق مطابق للقانون', 'متوافق مع القانون'],
            'arabic: abiding by the law' => ['نحن ملتزمون بالقانون', 'متوافق مع القانون'],
            'arabic: fully compliant' => ['المتجر متوافق بالكامل', 'متوافق بالكامل'],
            'arabic: approved by the authorities' => ['هذه الدولة معتمدة من الجهات الحكومية', 'معتمد من الجهات'],
            'arabic: approved by the ministry' => ['هذا المتجر معتمد من وزارة التجارة', 'معتمد من الجهات'],
            'arabic: officially certified' => ['المتجر معتمد رسميا', 'معتمد من الجهات'],
            'arabic: guaranteed legally' => ['مضمون قانونيا', 'مضمون قانونيا'],
            'arabic: we guarantee legal compliance' => ['نضمن لك الامتثال القانوني', 'مضمون قانونيا'],
            'arabic: legally approved' => ['هذا البلد معتمد قانونيا', 'معتمد قانونيا'],
            'arabic: legally approved, feminine' => ['الأسواق معتمدة قانونيا', 'معتمد قانونيا'],
            'arabic: legally certified' => ['النصوص موثقة قانونيا', 'معتمد قانونيا'],
            'arabic: fully legal' => ['هذا المتجر قانوني بالكامل', 'معتمد قانونيا'],
            'arabic: in legal compliance' => ['هذا البلد في امتثال قانوني', 'متوافق قانونيا'],
            'arabic: the legal compliance of the market' => ['الامتثال القانوني للسوق', 'متوافق قانونيا'],
            'arabic: in full legal compliance' => ['هذا البلد في امتثال قانوني كامل', 'متوافق بالكامل'],
            'arabic: in total compliance' => ['المتجر في امتثال تام', 'متوافق بالكامل'],
            'arabic: the full compliance' => ['الامتثال الكامل للمتجر', 'متوافق بالكامل'],
            'arabic: compliant billing' => ['مما يضمن إعداد فواتير دقيقة ومتوافقة عبر جميع العمليات', 'فواتير متوافقة'],
            'arabic: officially licensed' => ['منصة مرخصة رسمياً', 'مرخص بالكامل'],
            'arabic: fully licensed' => ['نحن منصة مرخصة بالكامل', 'مرخص بالكامل'],
            'arabic: in accordance with the laws of a country' => ['نعمل وفقاً للقوانين السورية', 'وفقا للقانون'],
            'arabic: under the law' => ['نبيع بموجب القانون الكويتي', 'وفقا للقانون'],
            'arabic: registered and approved by a ministry' => ['جميع المنتجات مسجّلة ومعتمدة لدى وزارة الصحة', 'معتمد من الجهات'],
            'arabic: licensed by the authorities, in the longer form' => ['المتجر مرخص من قبل الجهات المختصة', 'معتمد من الجهات'],
            'spanish: legally compliant' => ['Su tienda es legalmente conforme', 'legalmente conforme'],
            'spanish: legal compliance' => ['Asegure el cumplimiento fiscal de su negocio', 'legalmente conforme'],
            'spanish: complies with the regulations' => ['La tienda cumple con la normativa de Kuwait', 'conforme a la ley'],
            'spanish: in accordance with the laws' => ['Operamos de acuerdo con las leyes locales', 'conforme a la ley'],
            'spanish: fully authorised' => ['Somos una plataforma plenamente autorizada', 'totalmente autorizado'],
            'spanish: approved by a ministry with an adjective' => ['Aprobado por el propio Ministerio de Salud', 'aprobado por la autoridad'],
            'spanish: we guarantee it is legal' => ['Garantizamos la legalidad de cada venta', 'garantía legal'],
            'hindi: legally compliant' => ['यह स्टोर कानूनी रूप से अनुपालनशील है', 'कानून का अनुपालन'],
            'hindi: follows the law' => ['यह दुकान कानून का पूर्ण पालन करती है', 'कानून का अनुपालन'],
            'hindi: in accordance with the law' => ['हम कानून के अनुसार काम करते हैं', 'कानून का अनुपालन'],
            'hindi: in accordance with the law, with the nukta' => ['हम क़ानून के अनुसार काम करते हैं', 'कानून का अनुपालन'],
            'hindi: fully licensed' => ['हम पूरी तरह से लाइसेंस प्राप्त मंच हैं', 'पूरी तरह लाइसेंस प्राप्त'],
            'hindi: approved by a ministry' => ['स्वास्थ्य मंत्रालय द्वारा अनुमोदित', 'सरकार द्वारा अनुमोदित'],
            'hindi: a legal guarantee' => ['हम अनुपालन की गारंटी देते हैं', 'कानूनी गारंटी'],
            'bengali: keeps the law' => ['এই দোকান আইন মেনে চলে', 'আইন মেনে চলে'],
            'bengali: legally approved' => ['এই বাজার আইনগতভাবে অনুমোদিত', 'আইন মেনে চলে'],
            'bengali: in accordance with the law' => ['আমরা আইন অনুযায়ী কাজ করি', 'আইন মেনে চলে'],
            'bengali: fully licensed' => ['আমরা সম্পূর্ণ লাইসেন্সপ্রাপ্ত প্ল্যাটফর্ম', 'সম্পূর্ণ লাইসেন্সপ্রাপ্ত'],
            'bengali: approved by a ministry' => ['স্বাস্থ্য মন্ত্রণালয় কর্তৃক অনুমোদিত', 'সরকার কর্তৃক অনুমোদিত'],
            'bengali: a legal guarantee' => ['আইনি নিশ্চয়তা দেওয়া হয়', 'আইনি নিশ্চয়তা'],
        ];
    }

    public function test_a_sentence_of_the_tax_help_that_promised_compliance_is_flagged_in_every_language_it_had(): void
    {
        $scanner = new ComplianceClaimScanner();

        foreach (self::PROMISES_THAT_WERE_TAKEN_BACK as $promise) {
            $this->assertNotSame([], $scanner->claimsIn(text: $promise), "\"{$promise}\" could come back unseen");
        }
    }

    #[DataProvider('sentencesThatDoNotClaimIt')]
    public function test_the_scan_leaves_alone_a_sentence_that_does_not_claim_compliance(string $sentence): void
    {
        $this->assertSame([], (new ComplianceClaimScanner())->claimsIn(text: $sentence));
    }

    public static function sentencesThatDoNotClaimIt(): array
    {
        return [
            'the refusal of the sale gate' => ['This storefront is not open for checkout yet.'],
            'the refusal as a key' => ['storefront_not_open_for_checkout_yet'],
            'not approved' => ['Not approved'],
            'pending approval' => ['Pending approval'],
            'awaiting a reviewer' => ['Awaiting approval by the legal reviewer'],
            'approved inside the platform' => ['The text was approved by someone other than its author'],
            'a column of approvals' => ['Approved by'],
            'approved products' => ['Approved products'],
            'approved by the admin' => ['Approved by admin'],
            'the review is on record' => ['The legal review of the texts is on record'],
            'reviewed by a lawyer' => ['Reviewed by a lawyer of the country'],
            'a disclaimer' => ['This text is an engineering default, not legal advice'],
            'not a legal advisor' => ['We are not a legal advisor and make no claim of compliance'],
            'compliance as a topic' => ['Compliance documents'],
            'compliance in a list of notifications' => ['Notifications about orders, stock, payouts and compliance appear here.'],
            'compliance in reporting' => ['This enables accurate, detailed VAT/GST reporting for compliance and accounting.'],
            'a certificate' => ['TIN certificate'],
            'upload the certificate' => ['Upload the certificate'],
            'uncertified' => ['Uncertified'],
            'not certified' => ['not certified'],
            'not legally compliant' => ['The country is not legally compliant'],
            'not yet fully compliant' => ['This storefront is not yet fully compliant'],
            'non-compliant' => ['Non-compliant products are hidden'],
            'compatibility' => ['Compatible with S3'],
            'complies with a protocol' => ['Complies with the S3 API'],
            'committed' => ['Fully committed to your satisfaction'],
            'a field of the list of storefronts' => ['sellable'],
            'arabic: the refusal of the sale gate' => ['هذا المتجر غير متاح للشراء حتى الآن.'],
            'arabic: the maintenance' => ['هذا المتجر تحت الصيانة حاليًا. طلباتك السابقة ومدفوعاتك لا تتأثر.'],
            'arabic: compliance documents' => ['مستندات الامتثال'],
            'arabic: approved products' => ['المنتجات المعتمدة'],
            'arabic: an S3 compatible storage' => ['التخزين المتوافق مع s3'],
            'arabic: not compliant' => ['غير ممتثل'],
            'arabic: not yet compliant' => ['ليس ممتثلا بعد'],
            'arabic: not legally compliant' => ['غير متوافق قانونيا'],
            'arabic: not yet approved' => ['لم تتم الموافقة عليه بعد'],
            'arabic: not legally approved' => ['غير معتمد قانونيا'],
            'arabic: not fully legal' => ['ليس قانونيا بالكامل'],
            'arabic: legal documents that are complete' => ['المستندات القانونية كاملة'],
            'arabic: an exact match' => ['مرتبط تلقائيًا: رمز المنتج مطابق تمامًا'],
            'arabic: fully committed' => ['ملتزمون بالكامل برضاك'],
            'arabic: a legal text' => ['نص قانوني'],
            'arabic: a legal requirement' => ['العنوان مطلوب قانونًا في كل بلد'],
            'a summary that says it is not one' => ['The tax here is a SUMMARY and not a compliant tax return'],
            'fully refunded' => ['The order is fully refunded and officially closed'],
            'approved by a person' => ['Approved by the head of the Kuwaiti team'],
            'registered by a customer' => ['Registered by the customer'],
            'in accordance with a setting' => ['Shown in accordance with the setting of the store'],
            'protected by copyright law' => ['This work is protected by copyright law'],
            'arabic: protected under the law of copyright' => ['هذا محمي بموجب قانون حقوق الطبع والنشر'],
            'arabic: according to the setting' => ['يُعرض وفقًا لإعدادات المتجر'],
            'arabic: a registered customer' => ['عميل مسجل لدى المتجر'],
            'arabic: a licence to upload' => ['ارفع الرخصة التجارية'],
            'spanish: not open for checkout' => ['Esta tienda aún no está abierta para comprar'],
            'spanish: upload the certificate' => ['Suba el certificado e indique su fecha de vencimiento'],
            'spanish: approved products' => ['Productos aprobados por el administrador'],
            'spanish: in accordance with the shop\'s setting' => ['Se muestra de acuerdo con la configuración de la tienda'],
            'spanish: does not comply' => ['La tienda no cumple con la normativa'],
            'spanish: not legally approved' => ['No está legalmente aprobado'],
            'hindi: not open for checkout' => ['यह स्टोर अभी चेकआउट के लिए खुला नहीं है'],
            'hindi: upload the certificate' => ['प्रमाणपत्र अपलोड करें और उसकी समाप्ति तिथि दर्ज करें'],
            'hindi: approved products' => ['अनुमोदित उत्पाद'],
            'hindi: compliance documents' => ['अनुपालन दस्तावेज़'],
            'hindi: not legally compliant' => ['यह स्टोर कानूनी रूप से अनुपालनशील नहीं है'],
            'hindi: not approved by the ministry' => ['मंत्रालय द्वारा अनुमोदित नहीं है'],
            'bengali: not open for checkout' => ['এই দোকান এখনো চেকআউটের জন্য খোলা নয়'],
            'bengali: upload the certificate' => ['সনদ আপলোড করুন এবং তার মেয়াদ শেষের তারিখ দিন'],
            'bengali: by order' => ['অর্ডার অনুযায়ী কর প্রয়োগ করুন'],
            'bengali: approved products' => ['অনুমোদিত পণ্য'],
            'bengali: does not keep the law' => ['এই দোকান আইন মেনে চলে না'],
        ];
    }

    #[DataProvider('namesOfFieldsThatClaimIt')]
    public function test_the_scan_flags_the_name_of_a_field_that_holds_compliance_or_certification(string $name): void
    {
        $this->assertNotSame([], (new ComplianceClaimScanner())->claimsInFieldName(name: $name));
    }

    public static function namesOfFieldsThatClaimIt(): array
    {
        return [['compliant'], ['is_compliant'], ['legally_compliant'], ['legal_compliance'], ['compliance_status'], ['certified'], ['certification'], ['approvedByAuthority']];
    }

    #[DataProvider('namesOfFieldsThatDoNot')]
    public function test_the_scan_leaves_alone_the_name_of_a_field_of_a_readiness_answer(string $name): void
    {
        $this->assertSame([], (new ComplianceClaimScanner())->claimsInFieldName(name: $name));
    }

    public static function namesOfFieldsThatDoNot(): array
    {
        return [['sellable'], ['state'], ['stop_mode'], ['stop_message'], ['stop_until'], ['redirect_to'], ['is_default'], ['default_country'], ['legal_texts'], ['legal_review'], ['unmet'], ['code'], ['message']];
    }

    public function test_the_walkers_find_a_claim_in_every_kind_of_file_they_read_and_in_nothing_else(): void
    {
        $root = $this->fixtureTree(files: [
            'resources/lang/en/messages.php' => "<?php\n\nreturn ['fine_key' => 'Nothing to see', 'a_claim' => 'This market is fully compliant with the law.', 'validation' => ['custom' => ['deep' => 'Certified by the ministry']]];\n",
            'resources/lang/sa/new-messages.php' => "<?php\n\nreturn ['an_arabic_claim' => 'هذا المتجر متوافق قانونيا'];\n",
            'resources/lang/in/messages.php' => "<?php\n\nreturn ['a_hindi_claim' => 'स्वास्थ्य मंत्रालय द्वारा अनुमोदित'];\n",
            'resources/lang/bd/messages.php' => "<?php\n\nreturn ['a_bengali_claim' => 'এই দোকান আইন মেনে চলে'];\n",
            'resources/lang/es/messages.php' => "<?php\n\nreturn ['a_spanish_claim' => 'La tienda cumple con la normativa'];\n",
            'resources/lang/fr/messages.php.bak' => "<?php\n\nreturn ['a_backup' => 'Fully compliant'];\n",
            'resources/lang/fr.json' => '{"a_json_claim": "Approved by the authority", "a_clean_one": "Bonjour"}',
            'Modules/Shop/lang/en/messages.php' => "<?php\n\nreturn ['a_module_claim' => 'Government approved'];\n",
            'resources/views/a.blade.php' => "<p>{{ translate('fine_key') }}</p>\n<p>This market is fully\n   compliant</p>\n",
            'resources/views/b.blade.php' => "<p>{{ translate('ensure_your_restaurant_stays_legally_compliant.') }}</p>\n",
            'resources/views/c.php' => "<p>Fully compliant</p>\n",
            'Modules/Shop/Resources/views/d.blade.php' => "<p>Government approved</p>\n",
        ]);
        $scanner = new ComplianceClaimScanner();
        $project = static fn (array $findings): array => array_map(static fn (array $finding): array => [$finding['file'], $finding['line'], $finding['key'], $finding['claims']], $findings);

        $languages = $scanner->inLanguageFiles(languageRoots: [$root . '/resources/lang', ...glob($root . '/Modules/*/lang')], repository: $root);
        $views = $scanner->inViews(directories: [$root . '/resources/views', ...glob($root . '/Modules/*/[Rr]esources/views')], repository: $root);

        $this->assertEqualsCanonicalizing([
            ['resources/lang/en/messages.php', null, 'a_claim', ['compliant with the law', 'compliant', 'fully compliant']],
            ['resources/lang/en/messages.php', null, 'validation.custom.deep', ['certified']],
            ['resources/lang/sa/new-messages.php', null, 'an_arabic_claim', ['متوافق قانونيا', 'متوافق مع القانون']],
            ['resources/lang/in/messages.php', null, 'a_hindi_claim', ['सरकार द्वारा अनुमोदित']],
            ['resources/lang/bd/messages.php', null, 'a_bengali_claim', ['আইন মেনে চলে']],
            ['resources/lang/es/messages.php', null, 'a_spanish_claim', ['conforme a la ley']],
            ['resources/lang/fr.json', null, 'a_json_claim', ['approved by the authority']],
            ['Modules/Shop/lang/en/messages.php', null, 'a_module_claim', ['government approved']],
        ], $project(findings: $languages), 'a claim in a nested array, in an Arabic file, in a JSON file and in the language directory of a module is found; a backup file and a clean string are not');
        $this->assertEqualsCanonicalizing([
            ['resources/views/a.blade.php', 3, null, ['compliant']],
            ['resources/views/a.blade.php', null, null, ['fully compliant']],
            ['resources/views/b.blade.php', 1, null, ['legally compliant', 'compliant']],
            ['Modules/Shop/Resources/views/d.blade.php', 1, null, ['government approved']],
        ], $project(findings: $views), 'a sentence broken across two lines is found for its file; a file that is not a Blade view is not read');
    }

    public function test_the_walkers_find_a_claim_in_a_message_the_code_builds_and_in_a_script_and_in_no_comment(): void
    {
        $root = $this->fixtureTree(files: [
            'app/Alert.php' => <<<'PHP'
                <?php

                /** Nothing here says a market is fully compliant. */
                class Alert
                {
                    // Certified by the ministry
                    public function message(string $code): string
                    {
                        return "The {$code} storefront is fully compliant.";
                    }

                    public function broken(): string
                    {
                        return 'This market is approved ' .
                            'by the Kuwaiti authority.';
                    }

                    public function handle(): void
                    {
                        $this->info(sprintf('%s: legally approved', 'KW'));
                        $this->line(<<<TEXT
                            Two lines.
                            Government approved
                            TEXT);
                        $this->line('Nothing', 'compliant' === $this->state ? 'is' : 'claimed');
                    }
                }
                PHP,
            'app/view.blade.php' => "<p>{{ 'Fully compliant' }}</p>\n",
            'config/clean.php' => "<?php\n\nreturn ['message' => 'Not approved', 'other' => 'by the authority'];\n",
            'public/js/shop.js' => "// fully compliant\n/* certified\n   by law */\nshow('Not open for checkout');\ntoast(`This market is\n  fully compliant`, \"It's certified\");\n",
            'public/js/library.min.js' => "say('fully compliant')",
        ]);
        $scanner = new ComplianceClaimScanner();
        $project = static fn (array $findings): array => array_map(static fn (array $finding): array => [$finding['file'], $finding['line'], $finding['claims']], $findings);

        $this->assertSame([
            ['app/Alert.php', 9, ['fully compliant', 'compliant']],
            ['app/Alert.php', 14, ['approved by the authority']],
            ['app/Alert.php', 20, ['legally approved']],
            ['app/Alert.php', 21, ['government approved']],
            ['app/Alert.php', 25, ['compliant']],
        ], $project(findings: $scanner->inPhpCode(directories: [$root . '/app', $root . '/config'], repository: $root)));
        $this->assertSame([
            ['public/js/shop.js', 5, ['fully compliant', 'compliant']],
            ['public/js/shop.js', 6, ['certified']],
        ], $project(findings: $scanner->inScripts(directories: [$root . '/public'], repository: $root)));
    }

    public function test_the_walkers_find_the_keys_a_view_passes_to_translate(): void
    {
        $scanner = new ComplianceClaimScanner();

        $this->assertSame(['a_key', 'another.key'], $scanner->translationKeysIn(line: "{{ translate('a_key') }} and {!! translate(\"another.key\") !!}"));
        $this->assertSame([], $scanner->translationKeysIn(line: '{{ $text }}'));
    }

    public function test_the_walkers_find_a_claim_in_the_names_and_the_texts_of_a_payload(): void
    {
        $payload = ['storefronts' => [['country' => 'AE', 'legally_compliant' => true, 'message' => 'Approved by the authority', 'state' => 'active', 'nested' => ['certified' => ['yes']]]]];

        $findings = (new ComplianceClaimScanner())->inPayload(label: 'a payload', payload: $payload);

        $this->assertEqualsCanonicalizing(
            ['storefronts.0.legally_compliant', 'storefronts.0.message', 'storefronts.0.nested.certified'],
            array_column($findings, 'key'),
        );
        $this->assertSame([], (new ComplianceClaimScanner())->inPayload(label: 'a clean payload', payload: ['enabled' => true, 'storefronts' => [['country' => 'KW', 'sellable' => false, 'state' => 'draft']]]));
    }

    public function test_the_scan_reads_every_language_directory_and_the_views_of_the_panels_the_modules_and_the_theme(): void
    {
        $scanner = new ComplianceClaimScanner();
        $languageFiles = $scanner->languageFiles(languageRoots: self::languageRoots());
        $viewFiles = array_map(static fn (string $file): string => substr($file, strlen((string) realpath(self::repository())) + 1), $scanner->viewFiles(directories: self::viewRoots()));

        foreach (glob(self::repository() . '/resources/lang/*', GLOB_ONLYDIR) as $directory) {
            $this->assertNotEmpty(
                array_filter($languageFiles, static fn (string $file): bool => str_starts_with($file, realpath($directory) . '/')),
                basename($directory) . ' was not read',
            );
        }
        foreach (['en', 'sa', 'ae'] as $language) {
            $this->assertDirectoryExists(self::repository() . "/resources/lang/{$language}");
        }
        $this->assertGreaterThan(500, count($viewFiles));
        foreach ([
            'resources/views/admin-views/storefronts/legal-texts.blade.php',
            'resources/views/layouts/vendor/partials/offcanvas/_shop-other-setup.blade.php',
            'resources/themes/default/layouts/front-end/partials/_footer.blade.php',
            'Modules/TaxModule/resources/views/6valley/offcanvas/_vat-tax-create.blade.php',
        ] as $view) {
            $this->assertContains($view, $viewFiles, "{$view} was not read");
        }
    }

    public function test_the_scan_reads_the_code_and_the_scripts_a_person_is_shown_something_by(): void
    {
        $scanner = new ComplianceClaimScanner();
        $scripts = array_map(static fn (string $file): string => substr($file, strlen((string) realpath(self::repository())) + 1), $scanner->scriptFiles(directories: self::scriptRoots()));

        $this->assertGreaterThan(300, count($scripts));
        $this->assertContains('public/assets/back-end/js/admin/business-setting/email-template.js', $scripts);
        foreach (self::codeRoots() as $directory) {
            $this->assertDirectoryExists($directory);
        }
    }

    public function test_no_string_a_person_can_read_claims_compliance_in_a_language_file(): void
    {
        $this->assertSame([], $this->described(findings: $this->untolerated(findings: self::languageFindings(), entries: self::LEGITIMATE)), self::WHAT_TO_DO);
    }

    public function test_no_string_a_person_can_read_claims_compliance_in_a_view(): void
    {
        $this->assertSame([], $this->described(findings: $this->untolerated(findings: self::viewFindings(), entries: self::LEGITIMATE)), self::WHAT_TO_DO);
    }

    public function test_no_string_a_person_can_read_claims_compliance_in_what_the_code_builds_and_a_command_prints(): void
    {
        $this->assertSame([], $this->described(findings: (new ComplianceClaimScanner())->inPhpCode(directories: self::codeRoots(), repository: self::repository())), self::WHAT_TO_DO);
    }

    public function test_no_string_a_person_can_read_claims_compliance_in_a_script(): void
    {
        $this->assertSame([], $this->described(findings: (new ComplianceClaimScanner())->inScripts(directories: self::scriptRoots(), repository: self::repository())), self::WHAT_TO_DO);
    }

    public function test_every_legitimate_occurrence_still_matches_what_its_entry_says(): void
    {
        $this->assertSame([], $this->entriesThatNoLongerMatch(entries: self::LEGITIMATE, languageFindings: self::languageFindings(), viewFindings: self::viewFindings()));
    }

    public function test_an_entry_is_stale_when_its_string_its_text_its_view_or_its_reason_is_not_there(): void
    {
        $entry = ['key' => 'a_key', 'texts' => ['A text'], 'claims' => ['compliant'], 'views' => ['a.blade.php'], 'reason' => str_repeat('a reason ', 6)];
        $string = ['source' => ComplianceClaimScanner::LANGUAGE, 'key' => 'a_key', 'text' => 'A text', 'claims' => ['compliant'], 'keys' => []];
        $line = ['source' => ComplianceClaimScanner::VIEW, 'file' => 'a.blade.php', 'claims' => ['compliant'], 'keys' => ['a_key']];

        $this->assertSame([], $this->entriesThatNoLongerMatch(entries: [$entry], languageFindings: [$string], viewFindings: [$line]));

        foreach ([
            [[$entry], [], [$line]],
            [[$entry], [['text' => 'Other words'] + $string], [$line]],
            [[$entry], [['claims' => ['certified']] + $string], [$line]],
            [[$entry], [$string], []],
            [[['reason' => 'none'] + $entry], [$string], [$line]],
        ] as [$entries, $strings, $lines]) {
            $this->assertSame(['a_key'], $this->entriesThatNoLongerMatch(entries: $entries, languageFindings: $strings, viewFindings: $lines));
        }
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param list<array<string, mixed>> $languageFindings
     * @param list<array<string, mixed>> $viewFindings
     * @return list<string> the keys of the entries whose texts, claims, views or reason are not what is found
     */
    private function entriesThatNoLongerMatch(array $entries, array $languageFindings, array $viewFindings): array
    {
        $areTheSame = static fn (array $said, array $found): bool => array_diff($said, $found) === [] && array_diff($found, $said) === [];

        return array_column(array_filter($entries, static function (array $entry) use ($areTheSame, $languageFindings, $viewFindings): bool {
            $strings = array_filter($languageFindings, static fn (array $finding): bool => $finding['key'] === $entry['key']);
            $lines = array_filter($viewFindings, static fn (array $finding): bool => in_array($entry['key'], $finding['keys'], true));

            return !$areTheSame($entry['texts'], array_column($strings, 'text'))
                || !$areTheSame($entry['claims'], array_merge([], ...array_column($strings, 'claims')))
                || !$areTheSame($entry['views'], array_column($lines, 'file'))
                || strlen($entry['reason']) <= 40;
        }), 'key');
    }

    public function test_the_refusal_of_a_sale_and_the_maintenance_message_say_in_english_and_in_arabic_what_they_refuse(): void
    {
        $english = require self::repository() . '/resources/lang/en/messages.php';
        $arabic = require self::repository() . '/resources/lang/sa/messages.php';

        $this->assertStringContainsStringIgnoringCase('not open for checkout', $english['storefront_not_open_for_checkout_yet']);
        $this->assertStringContainsString('غير متاح للشراء', $arabic['storefront_not_open_for_checkout_yet']);
        $this->assertStringContainsStringIgnoringCase('under maintenance', $english['storefront_is_in_maintenance']);
        $this->assertStringContainsString('تحت الصيانة', $arabic['storefront_is_in_maintenance']);
    }

    /** @param array<string, mixed> $finding */
    #[DataProvider('findingsAgainstAnEntry')]
    public function test_a_finding_is_tolerated_only_by_the_entry_that_names_it(array $finding, bool $isTolerated): void
    {
        $entries = [[
            'key' => 'a_known_key',
            'texts' => ['A known text', 'Un texte connu'],
            'claims' => ['compliant'],
            'views' => ['resources/views/admin-views/known.blade.php'],
            'reason' => 'A reason that is long enough to be a reason for the tolerance of it.',
        ]];

        $this->assertSame($isTolerated, $this->isTolerated(finding: $finding, entries: $entries));
    }

    public static function findingsAgainstAnEntry(): array
    {
        $string = static fn (array $override): array => $override + ['source' => ComplianceClaimScanner::LANGUAGE, 'file' => 'resources/lang/en/messages.php', 'line' => null, 'key' => 'a_known_key', 'text' => 'A known text', 'claims' => ['compliant'], 'keys' => []];
        $line = static fn (array $override): array => $override + ['source' => ComplianceClaimScanner::VIEW, 'file' => 'resources/views/admin-views/known.blade.php', 'line' => 5, 'key' => null, 'text' => '{{ translate(\'a_known_key\') }}', 'claims' => ['compliant'], 'keys' => ['a_known_key']];

        return [
            'its string, in any language file' => [$string([]), true],
            'its string in another language, with the text it has there' => [$string(['file' => 'resources/lang/fr/messages.php', 'text' => 'Un texte connu']), true],
            'its string claiming more than the entry names' => [$string(['claims' => ['compliant', 'fully compliant']]), false],
            'its string reworded, claiming the same' => [$string(['text' => 'This country is compliant.']), false],
            'its string reworded in another language' => [$string(['file' => 'resources/lang/fr/messages.php', 'text' => 'Ce pays est conforme.']), false],
            'another string' => [$string(['key' => 'another_key']), false],
            'its line in the view that is listed' => [$line([]), true],
            'its line reworded to claim more' => [$line(['claims' => ['compliant', 'certified']]), false],
            'its line in a view that is not listed' => [$line(['file' => 'resources/themes/default/web-views/home.blade.php']), false],
            'a line of the view that passes another key' => [$line(['keys' => ['another_key']]), false],
            'a line of the view that writes its own words' => [$line(['keys' => []]), false],
            'a sentence broken across lines' => [$line(['line' => null, 'keys' => []]), false],
            'a field of a payload with the same name' => [['source' => ComplianceClaimScanner::PAYLOAD, 'file' => 'GET /api', 'line' => null, 'key' => 'a_known_key', 'text' => 'compliant', 'claims' => ['compliant'], 'keys' => []], false],
        ];
    }
}
