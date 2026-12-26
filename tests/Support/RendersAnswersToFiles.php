<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;

/** Holds an answer of the platform admin API to the committed file of it, or writes that file when a rebuild is asked for. */
trait RendersAnswersToFiles
{
    /** Writes the answer when a rebuild is asked for, and otherwise says that the committed file is what the server answers. */
    private function fixture(string $name, TestResponse $response): void
    {
        $path = self::DIRECTORY . '/' . $name . '.json';
        $rendered = $this->render($response);

        if (getenv(self::REBUILD) !== false) {
            file_put_contents($path, $rendered);

            return;
        }

        $this->assertFileExists($path, "{$name}: the API answers something no committed fixture holds. Rebuild with " . self::REBUILD . '=1 and read the diff.');
        $this->assertSame(
            file_get_contents($path),
            $rendered,
            "{$name}: what the API answers is not what the committed fixture says. Either the answer changed and the seller app's copy of this file has to change with it, or it changed by accident."
        );
    }

    /**
     * The status and the body of an answer as the text of the file: pretty printed, with a newline at the end.
     *
     * The answer goes in as the server sends it. Nothing is normalised, because nothing needs to be: the clock is frozen,
     * the world is seeded, and the one thing that moved -- the random name of the admin the helper makes -- is pinned by
     * giving the owner a name instead of masking the one it got.
     */
    private function render(TestResponse $response): string
    {
        $body = json_decode($response->getContent(), true);

        return json_encode(
            ['status' => $response->getStatusCode(), 'body' => $body],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . "\n";
    }
}
