<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\LinkComposer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ATypedAddressIsOneALinkMayLeadToTest extends TestCase
{
    /** @return array<string, array{0: string, 1: ?string}> */
    public static function addresses(): array
    {
        return [
            'another site' => ['https://example.com/a?b=1', 'https://example.com/a?b=1'],
            'a letter' => ['mailto:shop@example.com', 'mailto:shop@example.com'],
            'a call' => ['tel:+966500000000', 'tel:+966500000000'],
            'a script' => ['javascript:alert(1)', null],
            'a script in other letters' => [' JavaScript:alert(1)', null],
            'a page of its own' => ['data:text/html,x', null],
            'markup' => ['/products"><b>', null],
            'nothing' => ['  ', null],
        ];
    }

    #[DataProvider('addresses')]
    public function test_it_is_kept_as_typed_or_refused(string $typed, ?string $kept): void
    {
        $this->assertSame($kept, app(LinkComposer::class)->compose(kind: 'url', reference: $typed));
    }

    public function test_a_path_leads_into_the_shop(): void
    {
        $this->assertSame(url('/products'), app(LinkComposer::class)->compose(kind: 'url', reference: '/products'));
    }
}
