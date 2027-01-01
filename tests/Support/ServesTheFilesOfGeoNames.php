<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/** Answers in the place of the source, with the two countries of `tests/Fixtures/geography/geonames`. Nothing leaves the machine. */
trait ServesTheFilesOfGeoNames
{
    /** @param array<string, callable(string): string> $changed by the name of a file, what becomes of its text before it is served */
    protected function serveTheFilesOfGeoNames(array $changed = []): void
    {
        $text = static function (string $name) use ($changed): string {
            $text = (string) file_get_contents(base_path("tests/Fixtures/geography/geonames/{$name}"));

            return isset($changed[$name]) ? $changed[$name]($text) : $text;
        };
        $bodies = [];
        foreach (['countryInfo.txt', 'admin1CodesASCII.txt', 'admin2Codes.txt'] as $name) {
            $bodies["dump/{$name}"] = $text($name);
        }
        $bodies['dump/hierarchy.zip'] = $this->zipped('hierarchy.txt', $text('hierarchy.txt'));
        $bodies['dump/allCountries.zip'] = $this->zipped('allCountries.txt', $text('allCountries.txt'));
        $bodies['dump/alternateNamesV2.zip'] = $this->zipped('alternateNamesV2.txt', $text('alternateNamesV2.txt'));
        $bodies['zip/allCountries.zip'] = $this->zipped('allCountries.txt', $text('postal.txt'));
        foreach (['BH', 'KW'] as $country) {
            $ofTheCountry = implode('', preg_grep("/^(?:[^\t]*\t){8}{$country}\t/", explode("\x00", str_replace("\n", "\n\x00", $text('allCountries.txt')))));
            $bodies["dump/{$country}.zip"] = $this->zipped("{$country}.txt", $ofTheCountry);
            $bodies["dump/alternatenames/{$country}.zip"] = $this->zipped("{$country}.txt", $text('alternateNamesV2.txt'));
        }

        Http::fake(static function (Request $request) use ($bodies) {
            $body = $bodies[substr($request->url(), strlen('https://download.geonames.org/export/'))] ?? null;

            return $body === null ? Http::response('', 404) : Http::response($body, 200, ['Last-Modified' => 'Thu, 31 Dec 2026 02:00:00 GMT', 'Content-Length' => (string) strlen($body)]);
        });
    }

    private function zipped(string $name, string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'places');
        $archive = new ZipArchive();
        $archive->open($path, ZipArchive::OVERWRITE);
        $archive->addFromString($name, $text);
        $archive->close();
        $body = (string) file_get_contents($path);
        unlink($path);

        return $body;
    }
}
