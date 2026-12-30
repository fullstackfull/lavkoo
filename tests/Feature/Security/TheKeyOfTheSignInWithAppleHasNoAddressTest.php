<?php

namespace Tests\Feature\Security;

use App\Models\BusinessSetting;
use App\Services\Security\AppleSignInKey;
use App\Services\SocialLoginService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** A new key is written where no address leads, and the key a shop already has goes on working from its old place until the page is saved. */
class TheKeyOfTheSignInWithAppleHasNoAddressTest extends TestCase
{
    private const KEY = "-----BEGIN PRIVATE KEY-----\nnot a real one\n-----END PRIVATE KEY-----\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('private_keys');
    }

    public function test_an_uploaded_key_is_kept_among_the_private_files_and_read_back(): void
    {
        $name = $this->saved(kept: '', upload: UploadedFile::fake()->createWithContent('AuthKey_AB12.p8', self::KEY));

        $this->assertStringEndsWith('.p8', $name);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(self::KEY, app(AppleSignInKey::class)->read(name: $name));
        $this->assertStringStartsWith(storage_path('app/private/'), (require config_path('filesystems.php'))['disks']['private_keys']['root']);
    }

    public function test_the_key_of_a_running_shop_works_where_it_lies_and_its_folder_is_closed(): void
    {
        Storage::disk('public')->put('apple-login/2024-01-01-old.txt', self::KEY);

        $this->assertSame(self::KEY, app(AppleSignInKey::class)->read(name: '2024-01-01-old.txt'));
        $this->assertStringContainsString('Require all denied', (string) Storage::disk('public')->get('apple-login/.htaccess'));
    }

    public function test_the_next_save_moves_the_key_and_keeps_its_name(): void
    {
        Storage::disk('public')->put('apple-login/2024-01-01-old.txt', self::KEY);

        $this->assertSame('2024-01-01-old.txt', $this->saved(kept: '2024-01-01-old.txt'));
        Storage::disk('public')->assertMissing('apple-login/2024-01-01-old.txt');
        $this->assertSame(self::KEY, app(AppleSignInKey::class)->read(name: '2024-01-01-old.txt'));
    }

    public function test_a_name_that_is_no_file_of_the_folder_reads_nothing(): void
    {
        Storage::disk('public')->put('other.txt', 'x');

        foreach ([null, '', '../other.txt', 'gone.p8'] as $name) {
            try {
                app(AppleSignInKey::class)->read(name: $name);
                $this->fail('nothing is read for ' . var_export($name, true));
            } catch (RuntimeException $refusal) {
                $this->assertStringContainsString('Apple', $refusal->getMessage());
            }
        }
    }

    private function saved(string $kept, ?UploadedFile $upload = null): string
    {
        $setting = new BusinessSetting(['type' => 'apple_login', 'value' => json_encode([['login_medium' => 'apple', 'service_file' => $kept]])]);
        $request = Request::create('/', 'POST', ['client_id' => 'a', 'team_id' => 't', 'key_id' => 'k'], files: $upload ? ['service_file' => $upload] : []);

        return app(SocialLoginService::class)->getAppleData(request: $request, appleLogin: $setting, service: 'apple')[0]['service_file'];
    }
}
