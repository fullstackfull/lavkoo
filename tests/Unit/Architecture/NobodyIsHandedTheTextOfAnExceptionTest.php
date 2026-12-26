<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * What went wrong inside the shop names its tables, its files and its providers. Whoever asked, a shopper or somebody of the staff, is told that
 * something went wrong, and the log keeps the rest. A refusal the shop wrote itself has a class of its own, and its words are for whoever reads them.
 */
class NobodyIsHandedTheTextOfAnExceptionTest extends TestCase
{
    /** The classes that hold whatever failed, a query and a connection among them. */
    private const WHATEVER_FAILED = ['Exception', 'Throwable', 'Error', 'ErrorException', 'RuntimeException', 'LogicException', 'QueryException', 'PDOException', 'JsonException'];

    /** Many refusals of the panels are plain ones of this class, and a failed query is one too. They may be shown once a failed query was let through. */
    private const LET_A_FAILED_QUERY_THROUGH = '/\bcatch\s*\(\s*PDOException\s*(\$\w+)\s*\)\s*\{\s*throw\s+\1;\s*\}\s*$/';

    public function test_no_answer_carries_it(): void
    {
        $files = (new Finder())->files()->name('*.php')->in([app_path('Http'), app_path('Traits'), app_path('Utils'), app_path('Services/SellerAutomation'), base_path('Modules')]);
        $handedOver = [];
        $caught = 0;

        foreach ($files as $file) {
            $caught += preg_match_all('/\bcatch\s*\(/', $file->getContents());
            foreach ($this->handedOverIn(source: $file->getContents()) as $line) {
                $handedOver[] = substr($file->getRealPath(), strlen(base_path()) + 1) . ":$line";
            }
        }

        $this->assertGreaterThan(100, $caught, 'the census reads the controllers');
        $this->assertSame([], $handedOver, 'report() what failed and answer that something went wrong');
    }

    /** @return array<string, array{string, list<int>}> */
    public static function catches(): array
    {
        return [
            'in the answer' => ['<?php try { f(); } catch (\Exception $e) { return response()->json(["message" => $e->getMessage()]); }', [1]],
            'under another name, with the place' => ["<?php try { f(); }\ncatch (Foo|Throwable \$failure) { return ['line' => \$failure->getLine()]; }", [2]],
            'as a plain refusal' => ['<?php try { f(); } catch (RuntimeException $refusal) { return [$refusal->getMessage()]; }', [1]],
            'as a plain refusal, with a failed query let through' => ['<?php try { f(); } catch (PDOException $failure) { throw $failure; } catch (InvalidArgumentException|RuntimeException $refusal) { return [$refusal->getMessage()]; }', []],
            'in the log alone' => ['<?php try { f(); } catch (\Exception $e) { Log::error("x", ["why" => $e->getMessage()]); return 1; }', []],
            'reported' => ['<?php try { f(); } catch (\Exception $e) { report($e); return 1; }', []],
            'a refusal with a class of its own' => ['<?php try { f(); } catch (RefusedOrder $refusal) { return [$refusal->getMessage()]; }', []],
        ];
    }

    /** @param list<int> $lines */
    #[DataProvider('catches')]
    public function test_the_census_tells_an_answer_from_a_log(string $source, array $lines): void
    {
        $this->assertSame($lines, $this->handedOverIn(source: $source));
    }

    /** @return list<int> */
    private function handedOverIn(string $source): array
    {
        $code = implode('', array_map(static fn ($token) => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? preg_replace('/[^\n]/', '', $token[1]) : $token[1]) : $token, token_get_all($source)));
        preg_match_all('/\bcatch\s*\(([^)$]*)\$(\w+)\s*\)\s*(\{(?:[^{}]++|(?3))*\})/', $code, $catches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $lines = [];

        foreach ($catches as [$whole, [$types], [$name], [$body]]) {
            $caught = array_map(static fn (string $type): string => class_basename(trim($type)), explode('|', $types));
            $isARefusal = preg_match(self::LET_A_FAILED_QUERY_THROUGH, substr($code, 0, $whole[1])) === 1;
            $answered = preg_replace('/(?:Log::\w+|\breport|\blogger\(\)->\w+|\binfo)\s*(\((?:[^()]++|(?1))*\))/', '', $body);
            if (array_intersect($caught, $isARefusal ? array_diff(self::WHATEVER_FAILED, ['RuntimeException']) : self::WHATEVER_FAILED) !== [] && preg_match("/\\$$name\s*->\s*get(Message|Line|File|Trace|TraceAsString)\b/", $answered) === 1) {
                $lines[] = substr_count(substr($code, 0, $whole[1]), "\n") + 1;
            }
        }

        return $lines;
    }
}
