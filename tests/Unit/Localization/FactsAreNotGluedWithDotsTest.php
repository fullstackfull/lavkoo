<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Two facts never stand in one line with a dot between them ("KWD 5.000 · SAR 20"): in Arabic such a dot reads as a zero or a full stop. In markup the layout parts them,
 * in a line of text `sideBySide()` does, with the comma of the script.
 */
class FactsAreNotGluedWithDotsTest extends TestCase
{
    /** Where the dot is right, each with its reason. */
    private const THE_DOT_IS_RIGHT_IN = [
        'app/Services/Accounting/Odoo/OdooDraftBuilder.php' => 'the name of an entry in the books of Odoo, which entries already written there carry too',
        'app/Console/Commands/OdooDrainCommand.php' => 'a line of a log',
        'app/Console/Commands/OdooReconcileCommand.php' => 'a line of a log',
        'resources/views/admin-views/kohl/shop.blade.php' => 'the names of parts in code, on the page of samples',
        'resources/views/admin-views/deal/clearance-sale/partials/_product-add-list.blade.php' => 'being composed anew by another hand; goes with that page',
        'resources/views/admin-views/deal/clearance-sale/partials/_discount-update-modal.blade.php' => 'being composed anew by another hand; goes with that page',
    ];

    /** @return array<string, array{string, string}> */
    public static function placesWhereAReaderIsSpokenTo(): array
    {
        return [
            'the code' => ['app', '*.php'],
            'the add-ons' => ['Modules', '*.php'],
            'the pages' => ['resources/views', '*.blade.php'],
            'the theme' => ['resources/themes', '*.blade.php'],
            'the scripts of the panels' => ['resources/assets/lavkoo-panels', '*.js'],
            'the scripts of the editor' => ['resources/assets/lavkoo', '*.js'],
            'the texts of every language' => ['resources/lang', 'new-messages.php'],
        ];
    }

    #[DataProvider('placesWhereAReaderIsSpokenTo')]
    public function test_no_two_facts_are_glued_with_a_dot(string $folder, string $files): void
    {
        $glued = [];
        foreach (Finder::create()->files()->in(base_path($folder))->name($files) as $file) {
            $path = $folder . '/' . str_replace('\\', '/', $file->getRelativePathname());
            if (!isset(self::THE_DOT_IS_RIGHT_IN[$path]) && preg_match('/^.*·.*$/mu', $this->withoutComments($file->getContents()), $line)) {
                $glued[] = $path . ': ' . trim($line[0]);
            }
        }

        $this->assertSame([], $glued, 'Part the facts by their place on the page, or write them with sideBySide().');
    }

    public function test_facts_are_parted_by_the_comma_of_the_script(): void
    {
        session()->forget('direction');
        $this->assertSame('KWD 5.000, SAR 20.00', sideBySide(['KWD 5.000', null, '', 'SAR 20.00']));

        session()->put('direction', 'rtl');
        $this->assertSame('KWD 5.000، SAR 20.00', sideBySide(['KWD 5.000', 'SAR 20.00']));
    }

    private function withoutComments(string $source): string
    {
        return preg_replace(['/\{\{--.*?--\}\}/su', '#/\*.*?\*/#su', '#(?<![:"\'])//.*$#mu'], '', $source);
    }
}
