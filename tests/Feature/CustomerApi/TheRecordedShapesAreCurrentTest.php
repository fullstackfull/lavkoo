<?php

namespace Tests\Feature\CustomerApi;

use Tests\Support\CustomerV1Shapes;
use Tests\TestCase;

/**
 * The customer contract as a SET: every recorded file is driven by a case, every case has a file, and the manifest
 * carries the digest of each.
 *
 * It is a suite of its own because the contract is driven by two suites on two worlds ({@see AnswerShapesTest} and
 * {@see ConfigAnswerShapeTest}), so neither of them can see the whole set and ask these two questions of it. Both
 * matter: a file left behind by an endpoint nobody drives any more is a shape nobody checks, and without the
 * manifest the app's copy and this one could drift apart by a hand edit on either side with both suites staying
 * green -- which is the whole failure this contract exists to prevent, one repository further along.
 *
 * It needs no database, which is why it can ask them at all.
 */
class TheRecordedShapesAreCurrentTest extends TestCase
{
    public function test_every_recorded_shape_is_driven_by_a_case_and_every_case_has_a_file(): void
    {
        $recorded = array_values(array_diff(
            scandir(base_path(CustomerV1Shapes::DIRECTORY)) ?: [],
            ['.', '..', 'MANIFEST.json', 'README.md'],
        ));
        sort($recorded);

        $this->assertSame(
            CustomerV1Shapes::files(),
            $recorded,
            'every file in ' . CustomerV1Shapes::DIRECTORY . ' is driven by a case of Tests\Support\CustomerV1Shapes, and every case has a file',
        );
    }

    public function test_the_manifest_carries_the_digest_of_every_recorded_shape(): void
    {
        $file = base_path(CustomerV1Shapes::DIRECTORY . '/MANIFEST.json');
        $digests = [];

        foreach (CustomerV1Shapes::files() as $name) {
            $digests[$name] = hash_file('sha256', base_path(CustomerV1Shapes::DIRECTORY . '/' . $name));
        }

        ksort($digests);

        if (getenv(CustomerV1Shapes::UPDATE)) {
            file_put_contents($file, json_encode(['files' => $digests], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists($file);
        $this->assertSame(
            $digests,
            (array) json_decode((string) file_get_contents($file), true)['files'],
            'the manifest is stale: regenerate with ' . CustomerV1Shapes::UPDATE . '=1 and carry the files into lavkooapp',
        );
    }
}
