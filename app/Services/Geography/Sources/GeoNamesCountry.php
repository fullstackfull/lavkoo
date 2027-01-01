<?php

namespace App\Services\Geography\Sources;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceNameKind;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Package\PlaceRow;
use RuntimeException;

/**
 * Turns what GeoNames says of one country into the lines of a package, parents before what lies under them.
 *
 * A division is under the division whose code is the beginning of its own. A town is under the smallest division its codes name; where they name none it is under
 * the country, and no division is made up for it. A part of a town is under the town only where the file of relations says which. Divisions and the towns that
 * have parts are held in memory; all other places go through files cut small enough to be joined with their names one after the other.
 */
final class GeoNamesCountry
{
    private const DIVISIONS = [
        'ADM1' => PlaceLevel::First, 'ADM2' => PlaceLevel::Second, 'ADM3' => PlaceLevel::Third, 'ADM4' => PlaceLevel::Fourth, 'ADM5' => PlaceLevel::Fifth,
        'ADMD' => PlaceLevel::Area, 'TERR' => PlaceLevel::Area, 'PCLD' => PlaceLevel::Area, 'PCLF' => PlaceLevel::Area, 'PCLIX' => PlaceLevel::Area, 'PCLS' => PlaceLevel::Area,
    ];

    private const NO_LONGER = ['ADM1H', 'ADM2H', 'ADM3H', 'ADM4H', 'ADM5H', 'ADMDH', 'PPLQ', 'PPLH', 'PPLW', 'PPLCH'];

    /** What the source calls by these words is where people live. A word that is not here is counted and left out, and never taken for a town. */
    private const LIVED_IN = ['PPL', 'PPLA', 'PPLA2', 'PPLA3', 'PPLA4', 'PPLA5', 'PPLC', 'PPLF', 'PPLG', 'PPLL', 'PPLR', 'PPLS', 'PPLX', 'STLMT', 'PPLQ', 'PPLH', 'PPLW', 'PPLCH'];

    private const SEATS = ['PPLC' => 40, 'PPLG' => 30, 'PPLA' => 25, 'PPLA2' => 12, 'PPLA3' => 8, 'PPLA4' => 4, 'PPLA5' => 2];

    private const NUMBERS = ['wkdt' => 'wikidata', 'unlc' => 'unlocode', 'lauc' => 'lau'];

    /** As GeoNamesSorter lays a place. */
    private const COLUMNS = 12;

    private const PLACES_AT_ONCE = 20000;

    private const LATIN = '/^[\p{Latin}\p{Common}\p{Inherited}]+$/u';

    /** @var array<string, string> codes of a division, joined => its number */
    private array $divisions = [];

    /** @var array<string, string> a part of a town => the town */
    private array $partOf = [];

    /** @var array<string, int> number => how many active places are right under it */
    private array $under = [];

    /** @var array<string, int> */
    private array $leftOut = [];

    /** @var array<string, int> */
    private array $counts = [];

    private const NOT_IN_LATIN = ['ar', 'arz', 'fa', 'ur', 'ps', 'ckb', 'ug', 'sd', 'he', 'yi', 'ru', 'uk', 'be', 'bg', 'mk', 'mn', 'el', 'hy', 'ka', 'am', 'ti', 'hi', 'mr', 'ne', 'bn', 'as', 'pa', 'gu', 'or', 'ta', 'te', 'kn', 'ml', 'si', 'th', 'lo', 'my', 'km', 'ja', 'ko', 'zh'];

    /** @var list<string> */
    private array $languages = [];

    private GeoNamesPostcodes $postcodes;

    /** @var resource */
    private $out;

    /** @var \HashContext */
    private $hash;

    private int $rows = 0;

    /** @param array<int, int> $relations child => parent, those of the file of relations that are not about divisions */
    public function __construct(private readonly array $relations)
    {
    }

    /**
     * @param array{ref: string, languages: string, postal_pattern: string} $about the line of the country in the list of countries
     * @return array{files: array<string, array{path: string, rows: int, sha256: string}>, counts: array<string, int>, left_out: array<string, int>, postcodes: array<string, int>}
     */
    public function build(string $country, string $work, string $target, array $about): array
    {
        $this->languages = array_map(static fn (string $code): string => strtolower(strtok($code, '-') ?: ''), array_filter(explode(',', $about['languages'])));
        $this->postcodes = new GeoNamesPostcodes($country, "{$work}/{$country}.postal");
        $held = $this->whatIsHeld("{$work}/{$country}.places", $about['ref']);
        $buckets = $this->bucketsOf("{$work}/{$country}.places", $held);

        $this->out = fopen("{$target}/{$country}.places.ndjson.part", 'wb') ?: throw new RuntimeException('The folder of the package cannot be written.');
        $this->hash = hash_init('sha256');
        $names = $this->splitNames("{$work}/{$country}.names", $held, count($buckets));
        foreach ($this->parentsFirst($held, $about['ref']) as $ref) {
            $this->emit($held[$ref][0], $held[$ref][1], $names[$ref] ?? []);
        }
        unset($held, $names);
        foreach ($buckets as $number => $path) {
            $namesPath = "{$work}/{$country}.names.{$number}";
            $names = [];
            foreach (is_file($namesPath) ? LinesOfAFile::of($namesPath) : [] as $line) {
                $names[strtok($line, "\t")][] = $line;
            }
            foreach (LinesOfAFile::of($path) as $line) {
                $part = explode("\t", $line);
                $parent = array_pop($part);
                $this->emit($part, $parent, $names[$part[0]] ?? []);
            }
            unlink($path);
            is_file($namesPath) && unlink($namesPath);
        }
        fclose($this->out);
        $places = ['path' => "{$target}/{$country}.places.ndjson", 'rows' => $this->rows, 'sha256' => hash_final($this->hash)];
        rename($places['path'] . '.part', $places['path']);
        ksort($this->counts);

        return [
            'files' => array_filter(['places' => $places, 'postcodes' => $this->postcodes->write("{$target}/{$country}.postcodes.ndjson")]),
            'counts' => $this->counts,
            'left_out' => $this->leftOut,
            'postcodes' => $this->postcodes->counts(),
        ];
    }

    /**
     * The country itself, its divisions, and the towns that have parts.
     *
     * @return array<string, array{0: list<string>, 1: string}> number => [its columns, its parent once it is known]
     */
    private function whatIsHeld(string $path, string $countryRef): array
    {
        $held = [];
        $towns = [];
        $parts = [];
        foreach (LinesOfAFile::of($path) as $line) {
            $part = explode("\t", $line);
            if (count($part) < self::COLUMNS) {
                continue;
            }
            $ref = $part[0];
            if ($ref === $countryRef) {
                $held[$ref] = [$part, ''];
            } elseif ($part[5] === 'A' && isset(self::DIVISIONS[$part[6]])) {
                $held[$ref] = [$part, ''];
                $rank = $this->rank($part[6]);
                if ($rank > 0 && $rank < 5 && $part[6 + $rank] !== '' && $part[6 + $rank] !== '00') {
                    $this->divisions[implode('.', array_slice($part, 7, $rank))] ??= $ref;
                }
            } elseif ($part[5] === 'P' && !in_array($part[6], self::NO_LONGER, true)) {
                $parent = (string) ($this->relations[(int) $ref] ?? '');
                if ($part[6] === 'PPLX' && $parent !== '' && $parent !== $ref) {
                    $parts[$ref] = $parent;
                }
            }
        }
        if (!isset($held[$countryRef])) {
            throw new RuntimeException("The country itself is not among its places ({$countryRef}).");
        }
        $wanted = array_flip($parts);
        foreach ($wanted === [] ? [] : LinesOfAFile::of($path) as $line) {
            $part = explode("\t", $line);
            if (count($part) < self::COLUMNS) {
                continue;
            }
            if ($part[5] === 'P' && isset($wanted[$part[0]]) && !in_array($part[6], self::NO_LONGER, true)) {
                $towns[$part[0]] = [$part, ''];
            }
        }
        $this->partOf = array_filter($parts, static fn (string $town): bool => isset($towns[$town]));
        foreach ($this->partOf as $ref => $town) {
            for ($seen = [$ref => true], $next = $town; $next !== null; $next = $this->partOf[$next] ?? null) {
                if (isset($seen[$next])) {
                    unset($this->partOf[$ref]);
                    break;
                }
                $seen[$next] = true;
            }
        }
        $held += $towns;
        foreach ($held as $ref => [$part]) {
            $held[$ref][1] = (string) $ref === $countryRef ? '' : $this->parentOf($part, $countryRef);
        }

        return $held;
    }

    /** @param list<string> $part */
    private function parentOf(array $part, string $countryRef): string
    {
        if (isset($this->partOf[$part[0]])) {
            return $this->partOf[$part[0]];
        }
        $rank = $part[5] === 'A' ? $this->rank($part[6]) : 0;
        for ($depth = $rank > 0 ? $rank - 1 : 4; $depth > 0; $depth--) {
            $division = $part[6 + $depth] === '' ? null : ($this->divisions[implode('.', array_slice($part, 7, $depth))] ?? null);
            if ($division !== null && (string) $division !== $part[0]) {
                return (string) $division;
            }
        }

        return $countryRef;
    }

    /** Three codes stand for three ranks; a fourth rank has the fourth, and the fifth has no column of its own. */
    private function rank(string $code): int
    {
        return preg_match('/^ADM([1-4])$/', $code, $found) === 1 ? (int) $found[1] : ($code === 'ADM5' ? 5 : 0);
    }

    /**
     * Lays all the others into files of a size that fits, each line with its parent at the end.
     *
     * @param array<string, array{0: list<string>, 1: string}> $held
     * @return array<int, string>
     */
    private function bucketsOf(string $path, array $held): array
    {
        $countryRef = (string) array_key_first(array_filter($held, static fn (array $one): bool => $one[1] === ''));
        foreach ($held as $ref => [$part, $parent]) {
            if ($parent !== '') {
                $this->under[$parent] = ($this->under[$parent] ?? 0) + 1;
            }
        }
        $many = max(1, (int) ceil(filesize($path) / 90 / self::PLACES_AT_ONCE));
        $files = [];
        for ($number = 0; $number < $many; $number++) {
            $files[$number] = fopen("{$path}.{$number}", 'wb');
        }
        foreach (LinesOfAFile::of($path) as $line) {
            $part = explode("\t", $line);
            if (count($part) < self::COLUMNS) {
                continue;
            }
            if (isset($held[$part[0]])) {
                continue;
            }
            $isKnown = $part[5] === 'P' ? in_array($part[6], self::LIVED_IN, true) : in_array($part[6], self::NO_LONGER, true);
            if (!$isKnown) {
                $word = $part[6] === '' ? $part[5] : $part[6];
                $this->leftOut[$word] = ($this->leftOut[$word] ?? 0) + 1;
                continue;
            }
            $parent = $this->parentOf($part, $countryRef);
            if (!in_array($part[6], self::NO_LONGER, true)) {
                $this->under[$parent] = ($this->under[$parent] ?? 0) + 1;
            }
            fwrite($files[(int) $part[0] % $many], $line . "\t" . $parent . "\n");
        }
        array_map(fclose(...), $files);

        return array_map(static fn (int $number): string => "{$path}.{$number}", array_keys($files));
    }

    /**
     * @param array<string, mixed> $held
     * @return array<string, list<string>> the names of those that are held; the others go into a file beside their bucket
     */
    private function splitNames(string $path, array $held, int $many): array
    {
        if (!is_file($path)) {
            return [];
        }
        $names = [];
        $files = [];
        foreach (LinesOfAFile::of($path) as $line) {
            $ref = strtok($line, "\t");
            if (isset($held[$ref])) {
                $names[$ref][] = $line;
                continue;
            }
            $number = (int) $ref % $many;
            fwrite($files[$number] ??= fopen("{$path}.{$number}", 'wb'), $line . "\n");
        }
        array_map(fclose(...), $files);

        return $names;
    }

    /**
     * @param array<string, array{0: list<string>, 1: string}> $held
     * @return list<string>
     */
    private function parentsFirst(array $held, string $countryRef): array
    {
        $children = [];
        foreach ($held as $ref => [, $parent]) {
            $children[$parent][] = (string) $ref;
        }
        $order = [$countryRef];
        for ($at = 0; $at < count($order); $at++) {
            array_push($order, ...($children[$order[$at]] ?? []));
        }

        return $order;
    }

    /**
     * @param list<string> $part
     * @param list<string> $lines
     */
    private function emit(array $part, string $parent, array $lines): void
    {
        [$ref, $name, $ascii, $latitude, $longitude, $class, $code] = $part;
        $isOver = in_array($code, self::NO_LONGER, true);
        $level = match (true) {
            $parent === '' => PlaceLevel::Country,
            $class === 'P' => $code === 'PPLX' ? PlaceLevel::District : PlaceLevel::Locality,
            default => self::DIVISIONS[$isOver ? substr($code, 0, 4) : $code] ?? PlaceLevel::Area,
        };
        $population = (int) $part[11];
        [$names, $numbers, $postcodes, $keys] = $this->sayings($name, $ascii, $lines);

        $line = PlaceRow::line([
            'r' => $ref, 'u' => $parent, 'l' => $level->value, 'k' => $code, 'n' => $name, 'y' => (float) $latitude, 'x' => (float) $longitude,
            'p' => $population, 'w' => min(255, (int) round(log($population + 1, 2) * 8) + (self::SEATS[$code] ?? 0)),
            's' => $isOver ? 'historic' : 'active', 'c' => isset($this->under[$ref]) ? 1 : 0, 't' => $names, 'i' => $numbers, 'z' => $postcodes,
        ]) . "\n";
        fwrite($this->out, $line);
        hash_update($this->hash, $line);
        $this->rows++;
        $of = $level->value . ($isOver ? ':historic' : '');
        $this->counts[$of] = ($this->counts[$of] ?? 0) + 1;
        if (!$isOver) {
            $this->postcodes->meet($ref, $class, $part, array_keys($keys));
        }
    }

    /**
     * @param list<string> $lines number, language, name, preferred, colloquial, historic, from, to
     * @return array{0: list<list<mixed>>, 1: list<list<string>>, 2: list<string>, 3: array<string, true>}
     */
    private function sayings(string $name, string $ascii, array $lines): array
    {
        $mainKey = PlaceText::key($name);
        $asciiKey = PlaceText::key($ascii);
        $keys = [$mainKey => true];
        $names = [];
        $numbers = [];
        $postcodes = [];
        if ($asciiKey !== $mainKey && $asciiKey !== '') {
            $names[] = ['', $ascii, PlaceNameKind::Transliteration->value];
            $keys[$asciiKey] = true;
        }
        $without = [];
        foreach ($lines as $line) {
            [, $language, $called, $isPreferred, $isColloquial, $isOld, $from, $to] = explode("\t", $line);
            if ($language === 'post') {
                $postcodes[PlaceText::postcode($called)] ??= $called;
                continue;
            }
            if (isset(self::NUMBERS[$language])) {
                $numbers[] = [self::NUMBERS[$language], $called];
                continue;
            }
            $key = PlaceText::key($called);
            if ($key === '' || mb_strlen($called) > PlaceRow::MAX_NAME || strlen($language) > 12) {
                continue;
            }
            // The source keeps spellings in Latin letters under languages that are written otherwise: found by, and not shown as the name in that language.
            $language = $this->isSpelledInLatin($language, $called) ? '' : $language;
            $kind = match (true) {
                $isOld === '1' => PlaceNameKind::Old,
                $isColloquial === '1' => PlaceNameKind::Common,
                $language === '' => PlaceNameKind::Variant,
                in_array(strtolower(strtok($language, '-') ?: ''), $this->languages, true) => PlaceNameKind::Original,
                $key === $mainKey || $key === $asciiKey => PlaceNameKind::Transliteration,
                default => PlaceNameKind::Translation,
            };
            if ($language === '' && !in_array($kind, [PlaceNameKind::Old, PlaceNameKind::Common], true)) {
                $without[$key] ??= [$language, $called, $kind->value];
                continue;
            }
            $keys[$key] = true;
            $row = [$language, $called, $kind->value];
            if ($isPreferred === '1' || $from !== '' || $to !== '') {
                array_push($row, $isPreferred === '1' ? 1 : 0, mb_substr($from, 0, 20), mb_substr($to, 0, 20));
            }
            $names[] = $row;
        }
        // A spelling without a language that is looked for like a name already there adds nothing to find it by.
        foreach (array_diff_key($without, $keys) as $key => $row) {
            $names[] = $row;
            $keys[$key] = true;
        }

        return [$names, $numbers, array_values(array_filter($postcodes, static fn (string $code): bool => mb_strlen($code) <= 20)), $keys];
    }

    private function isSpelledInLatin(string $language, string $called): bool
    {
        return in_array(strtolower(strtok($language, '-') ?: ''), self::NOT_IN_LATIN, true) && preg_match('/^[\p{Latin}\P{L}\p{Lm}]*$/u', $called) === 1;
    }
}
