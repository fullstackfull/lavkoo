<?php

namespace Tests\Feature\Monitoring;

use App\Services\Analytics\VisitorContext;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TheBearerOfAnotherAppIsNotAskedOfPassportTest extends TestCase
{
    #[DataProvider('bearers')]
    public function test_only_a_token_of_passports_shape_reaches_its_guard(string $bearer, bool $asked): void
    {
        $guards = [];
        $request = Request::create('/api/v3/seller/seller-info');
        $request->headers->set('Authorization', "Bearer {$bearer}");
        $request->setUserResolver(static function (?string $guard = null) use (&$guards): null {
            $guards[] = $guard;

            return null;
        });

        app(VisitorContext::class)->resolve(request: $request);

        $this->assertSame($asked, in_array('api', $guards, true));
        $this->assertSame("Bearer {$bearer}", $request->headers->get('Authorization'));
    }

    public static function bearers(): array
    {
        return [
            'the token of a seller' => [str_repeat('a', 50), false],
            'the token of an administrator' => ['12|' . str_repeat('b', 48), false],
            'a token of passport' => ['head.claims.signature', true],
        ];
    }
}
