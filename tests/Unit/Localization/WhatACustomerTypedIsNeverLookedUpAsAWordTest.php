<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\TestCase;

/**
 * What a customer writes about a transfer (the name on the account, its number, the reference) and what a shop writes about the account it
 * is paid into stand on the pages as they were typed. Given to `translate()` they would be written into the files of the languages, where
 * every administrator of the texts reads them, and a name that happens to be a word would come out as that word. The NAMES of the fields
 * may be translated: the merchant chose them, and they are the same for everybody.
 */
class WhatACustomerTypedIsNeverLookedUpAsAWordTest extends TestCase
{
    /** Where such values are kept: a page that runs through one of these prints values somebody typed. */
    private const TYPED = '/payment_info|method_informations|offlineInfo|paymentInfo|withdrawal_method_fields|withdrawalMethodFields|method_info\b|accountInfo/i';

    public function test_no_page_translates_the_values_of_a_transfer(): void
    {
        $lists = 0;
        $translated = [];
        foreach ($this->views() as $view) {
            $source = file_get_contents($view);
            preg_match_all('/@?foreach\s*\((.+?)\s+as\s+\$\w+\s*=>\s*\$(\w+)\s*\)(.*?)@?endforeach/s', $source, $found, PREG_SET_ORDER);
            foreach ($found as [, $list, $value, $inside]) {
                if (!preg_match(self::TYPED, $list)) {
                    continue;
                }
                $lists++;
                if (preg_match('/(?:translate(?:IfKnown)?|inWords)\([^{}]*?\$' . $value . '\b(?!\s*[!=]==|\[)/', $inside, $where)) {
                    $translated[] = basename($view) . ': ' . $where[0];
                }
            }
        }

        $this->assertGreaterThanOrEqual(8, $lists, 'the pages that show a transfer were not found any more');
        $this->assertSame([], $translated);
    }

    public function test_the_reader_of_this_test_sees_what_it_forbids(): void
    {
        $this->assertSame(1, preg_match('/(?:translate(?:IfKnown)?|inWords)\([^{}]*?\$value\b(?!\s*[!=]==|\[)/', "{{ translate(str_replace('_', ' ', \$value)) }}"));
    }

    /** @return list<string> */
    private function views(): array
    {
        $root = dirname(__DIR__, 3);
        $views = [];
        foreach (['resources/views', 'resources/themes', 'Modules'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with((string) $file, '.blade.php')) {
                    $views[] = (string) $file;
                }
            }
        }

        return $views;
    }
}
