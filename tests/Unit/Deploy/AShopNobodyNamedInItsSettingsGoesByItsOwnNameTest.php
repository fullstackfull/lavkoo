<?php

namespace Tests\Unit\Deploy;

use Dotenv\Dotenv;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The mails about an alert, the app that keeps the second step of a sign-in and the payment provider all say the name of the application. */
class AShopNobodyNamedInItsSettingsGoesByItsOwnNameTest extends TestCase
{
    /** @return array<string, array{string|null}> */
    public static function settingsThatNameNoShop(): array
    {
        return [
            'the settings copied from the example' => [Dotenv::parse(file_get_contents(dirname(__DIR__, 3) . '/.env.example'))['APP_NAME'] ?? null],
            'the settings the framework comes with' => ['Laravel'],
            'the same with the time an update writes behind it' => ['laravel1766900000'],
            'a line without a name' => [''],
        ];
    }

    #[DataProvider('settingsThatNameNoShop')]
    public function test_the_shop_goes_by_its_own_name(?string $written): void
    {
        $this->assertNotSame('Laravel', $this->nameWith(null));
        $this->assertSame($this->nameWith(null), $this->nameWith($written));
    }

    public function test_a_name_somebody_chose_is_kept(): void
    {
        $this->assertSame(['Laravel lovers', 'My shop 24'], [$this->nameWith('Laravel lovers'), $this->nameWith('My shop 24')]);
    }

    /** The name the application goes by on a server whose settings say this. */
    private function nameWith(?string $written): string
    {
        $before = getenv('APP_NAME');
        $this->write($written);

        try {
            return (require base_path('config/app.php'))['name'];
        } finally {
            $this->write($before === false ? null : $before);
        }
    }

    private function write(?string $name): void
    {
        if ($name === null) {
            unset($_ENV['APP_NAME'], $_SERVER['APP_NAME']);
            putenv('APP_NAME');

            return;
        }

        $_ENV['APP_NAME'] = $_SERVER['APP_NAME'] = $name;
        putenv("APP_NAME=$name");
    }
}
