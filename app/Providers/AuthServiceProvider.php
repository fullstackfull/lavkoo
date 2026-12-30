<?php

namespace App\Providers;

use App\Services\Identity\OwnedTokenGuard;
use Illuminate\Auth\AuthManager;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\PassportUserProvider;
use Laravel\Passport\TokenRepository;
use League\OAuth2\Server\ResourceServer;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
         // 'App\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->registerPolicies();
        $this->askWhoseTokenItIs();
    }

    /** Puts the shop's own guard behind the driver `passport`, for every route that uses it. Passport registers its guard before any `boot()`. */
    private function askWhoseTokenItIs(): void
    {
        Auth::resolved(static function (AuthManager $auth): void {
            $auth->extend('passport', static function ($app, string $name, array $config): OwnedTokenGuard {
                $guard = new OwnedTokenGuard(
                    $app->make(ResourceServer::class),
                    new PassportUserProvider(Auth::createUserProvider($config['provider']), $config['provider']),
                    $app->make(TokenRepository::class),
                    $app->make(ClientRepository::class),
                    $app->make('encrypter'),
                    $app->make('request'),
                );
                $app->refresh('request', $guard, 'setRequest');

                return $guard;
            });
        });
    }
}
