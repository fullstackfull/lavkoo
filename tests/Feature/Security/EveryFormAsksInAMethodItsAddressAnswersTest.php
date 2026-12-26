<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * A form that posts to an address which only answers GET shows an error page to whoever sends it. Several routes may share one address and one name, so
 * the methods of the address are counted and not those of the route the name finds.
 *
 * It reads forms whose address is one named route written in the page. A form whose address a script writes, or a variable holds, is not seen here.
 */
final class EveryFormAsksInAMethodItsAddressAnswersTest extends TestCase
{
    public function test_no_form_is_sent_in_a_method_its_address_refuses(): void
    {
        $answered = [];
        foreach (Route::getRoutes() as $route) {
            $answered[$route->uri()] = [...$answered[$route->uri()] ?? [], ...$route->methods()];
        }
        $refused = [];
        $read = 0;
        foreach (Finder::create()->files()->in([resource_path('views'), resource_path('themes')])->name('*.blade.php') as $page) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', $page->getContents());
            preg_match_all('/<form\b((?:[^>]|(?<=[-=])>)*)>(.*?)<\/form>/is', $source, $forms, PREG_SET_ORDER);
            foreach ($forms as [, $attributes, $body]) {
                if (!preg_match('/action="\{\{\s*route\(\s*(?:name:\s*)?\'([^\']+)\'/', $attributes, $address) || ($route = Route::getRoutes()->getByName($address[1])) === null) {
                    continue;
                }
                $read++;
                $method = preg_match('/method="(\w+)"/i', $attributes, $written) ? strtoupper($written[1]) : 'GET';
                $method = $method === 'POST' && preg_match('/@method\(\'(\w+)\'\)|name="_method" value="(\w+)"/i', $body, $spoofed) ? strtoupper(end($spoofed)) : $method;
                if (!in_array($method, $answered[$route->uri()], true)) {
                    $refused[] = str_replace(base_path() . '/', '', $page->getPathname()) . " sends {$method} to {$address[1]}, which answers " . implode(', ', $answered[$route->uri()]);
                }
            }
        }

        $this->assertGreaterThan(300, $read, 'the forms are no longer read');
        $this->assertSame([], $refused);
    }
}
