<?php

namespace Tests\Unit\Architecture;

use App\Contracts\Repositories\RepositoryInterface;
use App\Models\DeliveryMan;
use App\Repositories\DeliveryManRepository;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * A repository asked to change a row that is not there answers `false`, which is what its own contract promises.
 *
 * ## The shape
 *
 * `App\Contracts\Repositories\RepositoryInterface::update(string $id, array $data): bool` is implemented 93 times in
 * `app/Repositories`. Forty-five of those implementations called `update()` straight off a row they had not read.
 * Forty-four were one line:
 *
 *     return $this->tag->find($id)->update($data);
 *
 * and the forty-fifth, `BannerRepository::update`, was the same dereference with a cache flush above it.
 *
 * `find()` answers `null` for an id no row carries, and calling a method on null is `Error: Call to a member function
 * update() on null` -- a fatal, where the signature one line above promises a boolean. Two implementations already read
 * the row first and said so, and they are where the fix comes from rather than from anything invented here:
 *
 *     $theme = $this->theme->find($id);
 *     return $theme ? $theme->update($data) : false;
 *
 * `ThemeRepository::update` and `RedirectRepository::update` have looked like that for as long as they have existed. The
 * forty-four now look the same, and `BannerRepository::update` keeps its own shape -- it answers `true` for a row it
 * updated, whatever `update()` returned, and now answers `false` for a row that was not there.
 *
 * ## What `false` does and does not fix
 *
 * It closes the crash and it does not close the LIE. A caller that ignores the return value now shows its operator a
 * success message for an action that touched nothing, where before it showed a 500 -- quieter, and still wrong. The
 * callers are a separate pass, and the first of them is in this same commit's sibling: the admin's three rider screens,
 * which is the pair the asymmetry census could not see until its pairing was widened (cards #355 to #358).
 *
 * So this class pins the floor, not the ceiling: a repository answers honestly, and whether the screen above it passes
 * that answer on is each screen's own test. A repository that goes back to dereferencing a row it has not read fails
 * here whatever its callers do.
 */
class EveryRepositoryAnswersFalseForARowThatIsNotThereTest extends TestCase
{
    /** Where the implementations live. */
    private const TREE = 'app/Repositories';

    /** The floor the census must clear, so it can never go quietly empty and pass. */
    private const IMPLEMENTATIONS = 90;

    public function test_the_contract_promises_a_boolean_so_false_is_an_answer_and_a_fatal_is_not(): void
    {
        $declared = (new ReflectionMethod(RepositoryInterface::class, 'update'))->getReturnType();

        $this->assertInstanceOf(ReflectionNamedType::class, $declared, 'the contract declares no return type at all');
        $this->assertSame('bool', $declared->getName(), 'the contract no longer promises a boolean, so `false` may no longer be the answer for a row that is not there');
        $this->assertFalse($declared->allowsNull(), 'the contract was widened to allow null, which is a different answer from false and nobody asked for it');
    }

    public function test_a_repository_asked_to_change_a_row_that_is_not_there_answers_false(): void
    {
        $repository = new DeliveryManRepository(new class extends DeliveryMan {
            /** The table holds no such rider, which is what the live `find()` answers with. */
            public function find($id, $columns = ['*'])
            {
                return null;
            }
        });

        $this->assertFalse(
            $repository->update(id: '999999', data: ['is_active' => 0]),
            'a repository handed an id no row carries did not answer false'
        );
    }

    public function test_the_same_repository_still_changes_a_row_that_is_there(): void
    {
        $row = new class extends DeliveryMan {
            /** @var array<string, mixed> */
            public array $written = [];

            public function update(array $attributes = [], array $options = [])
            {
                $this->written = $attributes;

                return true;
            }
        };

        // The row is handed over AFTER construction: Eloquent builds a fresh instance of a model class while it boots its
        // events, so a model whose constructor demands an argument cannot be used as a test double at all.
        $table = new class extends DeliveryMan {
            public ?DeliveryMan $row = null;

            public function find($id, $columns = ['*'])
            {
                return $this->row;
            }
        };
        $table->row = $row;

        $repository = new DeliveryManRepository($table);

        $this->assertTrue($repository->update(id: '7', data: ['is_active' => 1]), 'the found-row path stopped answering true');
        $this->assertSame(['is_active' => 1], $row->written, 'the found-row path stopped passing the data through');
    }

    public function test_no_implementation_dereferences_a_row_it_has_not_read(): void
    {
        $offenders = [];
        foreach (self::implementations() as $file => $body) {
            foreach (explode("\n", $body) as $line) {
                if (preg_match('/->find\(\s*\$\w+\s*(?:,[^)]*)?\)\s*->/', $line)) {
                    $offenders[] = $file . ': ' . trim($line);
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'A repository calls a method straight off a row it has not read, so an id with no row is a fatal where the',
            'contract promises a boolean:',
            ...$offenders,
            'Read the row into a variable and answer false, the way ThemeRepository::update and RedirectRepository::update',
            'have always done. Do NOT widen the return type: false is already in the contract.',
        ]));
    }

    public function test_every_implementation_that_reads_a_row_by_id_answers_false_when_it_is_not_there(): void
    {
        $silent = [];
        foreach (self::implementations() as $file => $body) {
            if (!str_contains($body, '->find($id)')) {
                continue;
            }

            if (!str_contains($body, 'false')) {
                $silent[] = $file;
            }
        }

        $this->assertSame([], $silent, implode("\n", [
            'A repository reads the row by id and never answers false, so it has no answer for a row that is not there:',
            ...$silent,
        ]));
    }

    public function test_the_census_still_reads_the_implementations_it_is_meant_to(): void
    {
        $this->assertGreaterThanOrEqual(
            self::IMPLEMENTATIONS,
            count(self::implementations()),
            'the census found almost no implementations of the contract, so it is reading the wrong thing and its silence means nothing'
        );
    }

    /**
     * The body of every `update(string $id, array $data): bool` in the tree, by the file it is in.
     *
     * @return array<string, string>
     */
    private static function implementations(): array
    {
        $bodies = [];
        foreach (glob(dirname(__DIR__, 3) . '/' . self::TREE . '/*.php') ?: [] as $path) {
            $source = file_get_contents($path);
            $at = strpos($source, 'public function update(string $id, array $data): bool');
            if ($at === false) {
                continue;
            }

            $open = strpos($source, '{', $at);
            $depth = 0;
            for ($position = $open; $position < strlen($source); $position++) {
                if ($source[$position] === '{') {
                    $depth++;
                } elseif ($source[$position] === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $bodies[self::TREE . '/' . basename($path)] = substr($source, $open, $position - $open + 1);
                        break;
                    }
                }
            }
        }

        return $bodies;
    }
}
