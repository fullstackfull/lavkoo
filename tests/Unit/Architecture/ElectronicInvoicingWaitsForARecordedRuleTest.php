<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * i:859 (R-018): electronic invoicing is built for a country only from a rule a tax adviser of that country has recorded.
 *
 * None has been recorded, so nothing of it is built, and this fails the day some is. Whoever builds it for a country adds the country here with the document
 * that holds its rule and the files that carry it out.
 */
class ElectronicInvoicingWaitsForARecordedRuleTest extends TestCase
{
    /** @var array<string, array{rule: string, files: list<string>}> country => the document of the rule under docs/gcc, and the files built from it */
    private const RULES_RECORDED_BY_AN_ADVISER = [];

    private const WHERE_CODE_LIVES = ['app', 'Modules', 'config', 'routes', 'database/migrations'];

    /** The names of the authorities' systems and formats, and the thing itself. MyFatoorah is a payment gateway and is none of them. */
    private const ITS_WORDS = '/\bzatca|(?<!my)fatoora(?!h)|(?<![a-z])e[-_]invoic|(?-i:(?<![a-z])EInvoic)|electronic[-_ ]?invoic|\bpeppol|\bubl\b|\bcsid\b/i';

    private static function namesIt(string $code): bool
    {
        $words = array_map(
            static fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text,
            PhpToken::tokenize($code),
        );

        return preg_match(self::ITS_WORDS, implode('', $words)) === 1;
    }

    public function test_no_code_does_it_for_a_country_without_a_recorded_rule(): void
    {
        $built = [];
        foreach (self::WHERE_CODE_LIVES as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = ltrim(substr($file->getPathname(), strlen(base_path())), '/');
                if ($file->getExtension() === 'php' && (preg_match(self::ITS_WORDS, $path) === 1 || self::namesIt((string) file_get_contents($file->getPathname())))) {
                    $built[] = $path;
                }
            }
        }
        sort($built);
        $allowed = array_merge(...array_values(array_column(self::RULES_RECORDED_BY_AN_ADVISER, 'files')), ...[[]]);
        sort($allowed);

        $this->assertSame($allowed, $built, 'electronic invoicing is built somewhere no recorded rule of a tax adviser covers');
        foreach (self::RULES_RECORDED_BY_AN_ADVISER as $country => $recorded) {
            $this->assertFileExists(base_path('docs/gcc/' . $recorded['rule']), "the rule of {$country} is not in the repository");
        }
    }

    public function test_the_reading_finds_what_it_looks_for_and_nothing_beside_it(): void
    {
        foreach (["<?php \$url = 'https://gw.zatca.example';", '<?php class EInvoiceClient {}', "<?php 'e_invoicing_enabled';", "<?php 'ElectronicInvoice';", "<?php 'fatoora';"] as $code) {
            $this->assertTrue(self::namesIt($code), $code);
        }
        foreach (["<?php 'generateInvoice';", "<?php 'generate_invoice';", "<?php 'generate-invoice';", "<?php 'myfatoorah';", "<?php class MyFatoorahInvoice {}", '<?php // e-invoicing duties'] as $code) {
            $this->assertFalse(self::namesIt($code), $code);
        }
    }
}
