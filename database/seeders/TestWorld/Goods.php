<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

/** The beauty and care goods of the test world, in English and Arabic. Invented names, no brand of anybody's, and not one word of a cure. */
final class Goods
{
    /** Each shelf: its name in both languages, the ready picture its goods are shown with, and what stands on it with a price in riyals and the sizes it comes in. */
    public const SHELVES = [
        'skin-care' => ['en' => 'Skin care', 'ar' => 'العناية بالبشرة', 'picture' => 'skincare', 'goods' => [
            ['Moisturising cream', 'كريم مرطب', 45, ['50 ml', '100 ml']], ['Face serum', 'سيروم للوجه', 95, ['30 ml', '50 ml']], ['Gentle cleanser', 'غسول لطيف', 38, ['150 ml', '250 ml']],
            ['Toner', 'تونر', 42, ['200 ml']], ['Eye cream', 'كريم للعينين', 78, ['15 ml']], ['Clay mask', 'قناع الطين', 55, ['75 ml', '150 ml']],
        ]],
        'sun-care' => ['en' => 'Sun care', 'ar' => 'العناية من الشمس', 'picture' => 'sun', 'goods' => [
            ['Sun cream', 'كريم للشمس', 65, ['50 ml', '100 ml']], ['After sun lotion', 'لوشن بعد الشمس', 48, ['200 ml']], ['Sun stick', 'ستيك للشمس', 52, ['20 g']],
        ]],
        'make-up' => ['en' => 'Make-up', 'ar' => 'المكياج', 'picture' => 'makeup', 'goods' => [
            ['Lipstick', 'أحمر شفاه', 49, []], ['Blusher', 'أحمر خدود', 58, []], ['Foundation', 'كريم أساس', 89, []], ['Mascara', 'ماسكارا', 62, []], ['Nail polish', 'طلاء أظافر', 22, []],
        ]],
        'fragrance' => ['en' => 'Fragrance', 'ar' => 'العطور', 'picture' => 'fragrance', 'goods' => [
            ['Eau de parfum', 'ماء عطر', 220, ['50 ml', '100 ml']], ['Body mist', 'بخاخ معطر للجسم', 65, ['250 ml']], ['Home fragrance', 'معطر للمنزل', 75, ['500 ml']],
        ]],
        'hair-care' => ['en' => 'Hair care', 'ar' => 'العناية بالشعر', 'picture' => 'haircare', 'goods' => [
            ['Shampoo', 'شامبو', 35, ['250 ml', '400 ml', '700 ml']], ['Conditioner', 'بلسم', 36, ['250 ml', '400 ml']], ['Hair oil', 'زيت للشعر', 54, ['100 ml']], ['Hair mask', 'قناع للشعر', 60, ['300 ml']],
        ]],
        'body-care' => ['en' => 'Body care', 'ar' => 'العناية بالجسم', 'picture' => 'personal', 'goods' => [
            ['Body lotion', 'لوشن للجسم', 40, ['250 ml', '400 ml']], ['Hand cream', 'كريم لليدين', 25, ['75 ml']], ['Bath soap', 'صابون للاستحمام', 18, ['100 g', '3 x 100 g']], ['Body scrub', 'مقشر للجسم', 47, ['200 ml']],
        ]],
        'men' => ['en' => 'For men', 'ar' => 'للرجال', 'picture' => 'men', 'goods' => [
            ['Beard oil', 'زيت للحية', 58, ['30 ml']], ['Shaving foam', 'رغوة حلاقة', 28, ['200 ml']], ['Face wash for men', 'غسول وجه للرجال', 39, ['150 ml']],
        ]],
        'tools-and-gifts' => ['en' => 'Tools and gifts', 'ar' => 'الأدوات والهدايا', 'picture' => 'gifts', 'goods' => [
            ['Brush set', 'طقم فرش', 110, []], ['Gift box', 'علبة هدايا', 180, []], ['Pocket mirror', 'مرآة صغيرة', 20, []], ['Hair brush', 'فرشاة شعر', 32, []],
        ]],
    ];

    /** Shelves whose goods come in colours instead of sizes. */
    public const IN_COLOURS = ['make-up'];

    /** @var array<string, string> */
    public const COLOURS = ['Rose' => '#C76B7E', 'Terracotta' => '#B5593B', 'Sand' => '#D9B99B', 'Plum' => '#6E3B4E', 'Coral' => '#E88873', 'Cocoa' => '#7B4F3A'];

    /** @var array<string, string> invented names, in Arabic letters by the Latin ones */
    public const BRANDS = [
        'Amberleaf' => 'أمبرليف', 'Bayt Zahra' => 'بيت زهرة', 'Cedarline' => 'سيدرلاين', 'Dunebloom' => 'ديونبلوم', 'Elvane' => 'إلفين', 'Fernwell' => 'فيرنويل', 'Glowmere' => 'غلومير', 'Halcyra' => 'هالسيرا',
        'Irisée Lane' => 'إيريزيه لين', 'Jasmora' => 'جاسمورا', 'Kohlune' => 'كوهلون', 'Lunara Bay' => 'لونارا باي', 'Mirwa' => 'ميروى', 'Nerolis' => 'نيروليس', 'Oasette' => 'أوازيت', 'Petalune' => 'بيتالون',
        'Quillaia' => 'كويلايا', 'Rimal Rose' => 'رمال روز', 'Sahlab & Co' => 'سحلب وشركاه', 'Tamrine' => 'تمرين', 'Umbra Silk' => 'أمبرا سيلك', 'Velouria' => 'فيلوريا', 'Wardia' => 'وردية', 'Zahrelle' => 'زهريل',
    ];

    /** @var array<string, string> the line of a brand, so that a shelf of two thousand goods does not repeat itself */
    public const LINES = [
        'Aloe' => 'الصبار', 'Rose water' => 'ماء الورد', 'Oat milk' => 'حليب الشوفان', 'Honey' => 'العسل', 'Green tea' => 'الشاي الأخضر', 'Argan' => 'الأرغان', 'Cotton' => 'القطن', 'Jasmine' => 'الياسمين',
        'Olive' => 'الزيتون', 'Lavender' => 'اللافندر', 'Almond' => 'اللوز', 'Coconut' => 'جوز الهند', 'Musk' => 'المسك', 'Amber' => 'العنبر', 'Vanilla' => 'الفانيلا', 'Mint' => 'النعناع',
    ];

    /** @var array<string, string> */
    public const FIRST_NAMES = [
        'Salma' => 'سلمى', 'Huda' => 'هدى', 'Rana' => 'رنا', 'Layan' => 'ليان', 'Dana' => 'دانة', 'Maha' => 'مها', 'Nour' => 'نور', 'Yara' => 'يارا', 'Omar' => 'عمر', 'Karim' => 'كريم', 'Sami' => 'سامي', 'Tariq' => 'طارق', 'Ziad' => 'زياد', 'Fahad' => 'فهد', 'Majed' => 'ماجد', 'Hani' => 'هاني',
    ];

    /** @var array<string, string> family names nobody has: each says that it is a test */
    public const FAMILY_NAMES = ['Testani' => 'تستاني', 'Mithali' => 'المثالي', 'Tajribi' => 'التجريبي', 'Namuthaji' => 'النموذجي', 'Khayali' => 'الخيالي', 'Iftiradi' => 'الافتراضي'];
}
