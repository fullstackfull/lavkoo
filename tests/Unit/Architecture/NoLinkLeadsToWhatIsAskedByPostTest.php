<?php

namespace Tests\Unit\Architecture;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Routes;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * A link and a form without a method ask by GET. Where the address only answers POST, the person who presses it is shown "method not allowed".
 * A link asks by POST when it carries `data-by-post` (change-by-post.js). Read are the names written in the page; one built by a script is not.
 */
final class NoLinkLeadsToWhatIsAskedByPostTest extends TestCase
{
    public function test_every_link_and_form_asks_the_way_its_address_answers(): void
    {
        $answeringGet = array_flip(array_map(static fn (Route $route): string => $route->uri(), Routes::getRoutes()->getRoutesByMethod()['GET']));
        $wrong = [];
        foreach (['resources/views', 'resources/themes', 'Modules'] as $root) {
            foreach (File::allFiles(base_path($root)) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    array_push($wrong, ...$this->wrongOf(file: $file, root: $root, answeringGet: $answeringGet));
                }
            }
        }
        sort($wrong);

        $this->assertSame([], array_values(array_unique($wrong)));
    }

    /**
     * @param array<string, int> $answeringGet
     * @return list<string>
     */
    private function wrongOf(SplFileInfo $file, string $root, array $answeringGet): array
    {
        $page = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
        preg_match_all('/<(a|form)\b((?:[^>"\']|"(?:\{\{.*?\}\}|[^"])*"|\'(?:\{\{.*?\}\}|[^\'])*\'|(?<=[-=])>)*)>/s', $page, $tags, PREG_SET_ORDER);

        $wrong = [];
        foreach ($tags as [, $tag, $says]) {
            $names = $tag === 'a' ? 'href' : 'action';
            if (str_contains($says, 'data-by-post') || preg_match('/\bmethod\s*=\s*["\'](?:post|\{\{)/i', $says) === 1 || preg_match('/\b' . $names . '\s*=\s*(["\'])((?:\{\{.*?\}\}|(?!\1).)*)\1/s', $says, $address) !== 1) {
                continue;
            }
            preg_match_all('/(?<![\w>])route\(\s*(?:name:\s*)?[\'"]([\w.\-]+)[\'"]/', $address[2], $routes);
            foreach ($routes[1] as $name) {
                $route = Routes::getRoutes()->getByName($name);
                if ($route instanceof Route && !isset($answeringGet[$route->uri()])) {
                    $wrong[] = "$root/{$file->getRelativePathname()} <$tag> $name";
                }
            }
        }

        return $wrong;
    }
}
